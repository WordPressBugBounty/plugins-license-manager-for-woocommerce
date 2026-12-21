<?php

namespace LicenseManagerForWooCommerce\Api\V2;

use LicenseManagerForWooCommerce\Abstracts\RestController as LMFWC_REST_Controller;
use LicenseManagerForWooCommerce\Repositories\Resources\ApiKey as ApiKeyResourceRepository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined('ABSPATH') || exit;

/**
 * Creates a dedicated, revocable REST API key for the mobile-app QR pairing flow.
 */
class MobileApp extends LMFWC_REST_Controller
{
    /**
     * @var string
     */
    protected $namespace = 'lmfwc/v2';

    /**
     * @var string
     */
    protected $rest_base = 'mobile-app';

    /**
     * User meta key holding devices registered by the mobile app.
     */
    const DEVICES_META = 'lmfwc_mobile_app_devices';

    /**
     * User meta key holding all mobile-app pairing API key IDs.
     */
    const KEY_IDS_META = 'lmfwc_mobile_app_api_key_ids';

    /**
     * User meta key holding unused QR pairing keys until they are scanned or expire.
     */
    const PENDING_META = 'lmfwc_mobile_app_pending_keys';

    /**
     * Legacy single-key meta, kept in sync for older builds.
     */
    const LEGACY_KEY_META = 'lmfwc_mobile_app_api_key_id';

    /**
     * Unused QR pairing keys expire after 5 minutes if they are never scanned.
     */
    const PAIRING_TTL = 300;

    /**
     * Register mobile application pairing routes.
     *
     * @return void
     */
    public function register_routes()
    {
        register_rest_route(
            $this->namespace,
            $this->rest_base . '/status',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array($this, 'getStatus'),
                    'permission_callback' => array($this, 'permissionCallback'),
                ),
            )
        );

        register_rest_route(
            $this->namespace,
            $this->rest_base . '/pairing',
            array(
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array($this, 'createPairing'),
                    'permission_callback' => array($this, 'permissionCallback'),
                ),
            )
        );

        register_rest_route(
            $this->namespace,
            $this->rest_base . '/devices',
            array(
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array($this, 'registerDevice'),
                    'permission_callback' => array($this, 'permissionCallback'),
                ),
            )
        );

        register_rest_route(
            $this->namespace,
            $this->rest_base . '/devices/(?P<device_id>[A-Za-z0-9_\-]+)',
            array(
                array(
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => array($this, 'removeDevice'),
                    'permission_callback' => array($this, 'permissionCallback'),
                ),
            )
        );
    }

    /**
     * Devices registered by the mobile app for the given WordPress user.
     *
     * @param int $userId
     *
     * @return array<string, array>
     */
    private function getDevices($userId)
    {
        $devices = get_user_meta($userId, self::DEVICES_META, true);

        return is_array($devices) ? $devices : array();
    }

    /**
     * Devices as a list, most recently seen first.
     *
     * @param int $userId
     *
     * @return array
     */
    private function getDeviceList($userId)
    {
        $devices = array_values($this->getDevices($userId));

        usort(
            $devices,
            function ($a, $b) {
                return strcmp((string) ($b['last_seen'] ?? ''), (string) ($a['last_seen'] ?? ''));
            }
        );

        return $devices;
    }

    /**
     * Mobile-app pairing key IDs for this WordPress user.
     *
     * @param int $userId
     *
     * @return int[]
     */
    private function getKeyIds($userId)
    {
        $ids = get_user_meta($userId, self::KEY_IDS_META, true);
        $ids = is_array($ids) ? array_map('absint', $ids) : array();

        $legacyId = absint(get_user_meta($userId, self::LEGACY_KEY_META, true));
        if ($legacyId && !in_array($legacyId, $ids, true)) {
            $ids[] = $legacyId;
            update_user_meta($userId, self::KEY_IDS_META, array_values(array_unique(array_filter($ids))));
        }

        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * @param int   $userId
     * @param int[] $ids
     *
     * @return void
     */
    private function saveKeyIds($userId, $ids)
    {
        $ids = array_values(array_unique(array_filter(array_map('absint', $ids))));

        if ($ids) {
            update_user_meta($userId, self::KEY_IDS_META, $ids);
            update_user_meta($userId, self::LEGACY_KEY_META, end($ids));
            return;
        }

        delete_user_meta($userId, self::KEY_IDS_META);
        delete_user_meta($userId, self::LEGACY_KEY_META);
    }

    /**
     * Unused QR keys waiting to be scanned.
     *
     * @param int $userId
     *
     * @return array<int, array{id:int, created_at:int}>
     */
    private function getPendingKeys($userId)
    {
        $pending = get_user_meta($userId, self::PENDING_META, true);

        return is_array($pending) ? $pending : array();
    }

    /**
     * @param int   $userId
     * @param array $pending
     *
     * @return void
     */
    private function savePendingKeys($userId, $pending)
    {
        $pending = array_values($pending);

        if ($pending) {
            update_user_meta($userId, self::PENDING_META, $pending);
            return;
        }

        delete_user_meta($userId, self::PENDING_META);
    }

    /**
     * Deletes pairing keys that were generated but never scanned, once the QR TTL elapses.
     * Connected (used) keys are left untouched.
     *
     * @param int $userId
     *
     * @return void
     */
    private function pruneUnusedPairings($userId)
    {
        $repository = ApiKeyResourceRepository::instance();
        $keyIds     = $this->getKeyIds($userId);
        $pending    = $this->getPendingKeys($userId);
        $devices    = $this->getDevices($userId);
        $now        = time();
        $keptIds    = array();
        $keptPending = array();

        $pendingById = array();
        foreach ($pending as $item) {
            $pendingId = absint($item['id'] ?? 0);
            if ($pendingId) {
                $pendingById[$pendingId] = absint($item['created_at'] ?? 0);
            }
        }

        foreach ($keyIds as $keyId) {
            $apiKey = $repository->find($keyId);
            if (!$apiKey || (int) $apiKey->getUserId() !== $userId) {
                unset($pendingById[$keyId]);
                continue;
            }

            $usedByDevice = false;
            foreach ($devices as $device) {
                if (absint($device['api_key_id'] ?? 0) === $keyId) {
                    $usedByDevice = true;
                    break;
                }
            }

            $isUsed = $usedByDevice || (bool) $apiKey->getLastAccess();
            if ($isUsed) {
                $keptIds[] = $keyId;
                unset($pendingById[$keyId]);
                continue;
            }

            $createdAt = $pendingById[$keyId] ?? 0;
            $expired   = $createdAt ? ($now - $createdAt) >= self::PAIRING_TTL : false;

            if ($expired) {
                $repository->delete(array($keyId));
                unset($pendingById[$keyId]);
                continue;
            }

            $keptIds[] = $keyId;
            if ($createdAt) {
                $keptPending[] = array(
                    'id'         => $keyId,
                    'created_at' => $createdAt,
                );
            }
        }

        $this->saveKeyIds($userId, $keptIds);
        $this->savePendingKeys($userId, $keptPending);
    }

    /**
     * @param int $userId
     * @param int $keyId
     *
     * @return void
     */
    private function deletePairingKey($userId, $keyId)
    {
        $keyId      = absint($keyId);
        $repository = ApiKeyResourceRepository::instance();
        $apiKey     = $keyId ? $repository->find($keyId) : false;

        if ($apiKey && (int) $apiKey->getUserId() === $userId) {
            $repository->delete(array($keyId));
        }

        $this->saveKeyIds(
            $userId,
            array_values(array_filter($this->getKeyIds($userId), function ($id) use ($keyId) {
                return (int) $id !== $keyId;
            }))
        );

        $this->savePendingKeys(
            $userId,
            array_values(array_filter($this->getPendingKeys($userId), function ($item) use ($keyId) {
                return absint($item['id'] ?? 0) !== $keyId;
            }))
        );
    }

    /**
     * API key ID used by the current mobile-app request, if any.
     *
     * @return int
     */
    private function getCurrentApiKeyId()
    {
        $consumerKey = '';

        if (!empty($_GET['consumer_key'])) {
            $consumerKey = wp_unslash($_GET['consumer_key']);
        } elseif (!empty($_SERVER['PHP_AUTH_USER'])) {
            $consumerKey = $_SERVER['PHP_AUTH_USER'];
        }

        if (!$consumerKey) {
            return 0;
        }

        global $wpdb;

        $keyId = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}lmfwc_api_keys WHERE consumer_key = %s",
                lmfwc_api_hash($consumerKey)
            )
        );

        return absint($keyId);
    }

    /**
     * @param int $userId
     *
     * @return bool
     */
    private function hasActivePairing($userId)
    {
        $repository = ApiKeyResourceRepository::instance();

        foreach ($this->getKeyIds($userId) as $keyId) {
            $apiKey = $repository->find($keyId);
            if ($apiKey && (int) $apiKey->getUserId() === $userId) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns only non-sensitive pairing-screen state.
     *
     * @return \WP_REST_Response|WP_Error
     */
    public function getStatus()
    {
        if (!$this->permissionCheck('license', 'read')) {
            return new WP_Error(
                'lmfwc_rest_cannot_view',
                __('Sorry, you cannot view this resource.', 'license-manager-for-woocommerce'),
                array('status' => $this->authorizationRequiredCode())
            );
        }

        $userId = get_current_user_id();
        $this->pruneUnusedPairings($userId);

        $devices = $this->getDeviceList($userId);
        $hasKey  = $this->hasActivePairing($userId);

        // Older app builds authenticate with the pairing key but never call
        // the /devices endpoint. If a key has been used, surface a fallback
        // entry so the admin still sees that a device is connected.
        if ($hasKey && !$devices) {
            $repository = ApiKeyResourceRepository::instance();
            foreach ($this->getKeyIds($userId) as $keyId) {
                $apiKey = $repository->find($keyId);
                if (!$apiKey || !$apiKey->getLastAccess()) {
                    continue;
                }

                $devices[] = array(
                    'id'           => 'paired-key-' . $keyId,
                    'api_key_id'   => $keyId,
                    'name'         => __('Paired mobile device', 'license-manager-for-woocommerce'),
                    'platform'     => '',
                    'model'        => '',
                    'os_version'   => '',
                    'app_version'  => '',
                    'connected_at' => $apiKey->getLastAccess(),
                    'last_seen'    => $apiKey->getLastAccess(),
                );
            }
        }

        return $this->response(
            true,
            array(
                'has_api_key' => $hasKey,
                'site_url'    => home_url('/'),
                'rest_url'    => rest_url($this->namespace . '/'),
                'plan'        => apply_filters('lmfwc_mobile_app_plan', 'free'),
                'devices'     => $devices,
            ),
            200,
            $this->rest_base . '/status'
        );
    }

    /**
     * Adds a new pairing key and returns the QR payload once.
     * Existing connected keys and devices are left untouched. Unused QR keys
     * that were never scanned expire after PAIRING_TTL seconds.
     *
     * @return \WP_REST_Response|WP_Error
     */
    public function createPairing(WP_REST_Request $request)
    {
        if (!$this->permissionCheck('license', 'create')) {
            return new WP_Error(
                'lmfwc_rest_cannot_create',
                __('Sorry, you cannot create this resource.', 'license-manager-for-woocommerce'),
                array('status' => $this->authorizationRequiredCode())
            );
        }

        $userId     = get_current_user_id();
        $user       = get_userdata($userId);
        $repository = ApiKeyResourceRepository::instance();

        $this->pruneUnusedPairings($userId);

        $consumerKey    = 'ck_' . lmfwc_rand_hash();
        $consumerSecret = 'cs_' . lmfwc_rand_hash();
        $apiKey         = $repository->insert(
            array(
                'user_id'         => $userId,
                'description'     => __('Mobile App Pairing', 'license-manager-for-woocommerce'),
                'permissions'     => 'read_write',
                'consumer_key'    => lmfwc_api_hash($consumerKey),
                'consumer_secret' => $consumerSecret,
                'truncated_key'   => substr($consumerKey, -7),
            )
        );

        if (!$apiKey) {
            return new WP_Error(
                'lmfwc_mobile_app_key_error',
                __('Unable to create the mobile app REST API key.', 'license-manager-for-woocommerce'),
                array('status' => 500)
            );
        }

        $keyId  = (int) $apiKey->getId();
        $keyIds = $this->getKeyIds($userId);
        $keyIds[] = $keyId;
        $this->saveKeyIds($userId, $keyIds);

        $pending   = $this->getPendingKeys($userId);
        $pending[] = array(
            'id'         => $keyId,
            'created_at' => time(),
        );
        $this->savePendingKeys($userId, $pending);

        $payload = array(
            'version'         => 1,
            'site_url'        => home_url('/'),
            'rest_url'        => rest_url($this->namespace . '/'),
            'consumer_key'    => $consumerKey,
            'consumer_secret' => $consumerSecret,
            'plan'            => apply_filters('lmfwc_mobile_app_plan', 'free'),
            'email'           => $user ? $user->user_email : '',
            'username'        => $user ? $user->display_name : '',
        );

        return $this->response(
            true,
            array(
                'api_key_created' => true,
                'qr_payload'      => $payload,
                'expires_in'      => self::PAIRING_TTL,
            ),
            201,
            $this->rest_base . '/pairing'
        );
    }

    /**
     * Registers (or refreshes) the calling mobile device. Called by the app
     * right after a successful QR pairing and on subsequent launches.
     *
     * @return \WP_REST_Response|WP_Error
     */
    public function registerDevice(WP_REST_Request $request)
    {
        if (!$this->permissionCheck('license', 'create')) {
            return new WP_Error(
                'lmfwc_rest_cannot_create',
                __('Sorry, you cannot create this resource.', 'license-manager-for-woocommerce'),
                array('status' => $this->authorizationRequiredCode())
            );
        }

        $deviceId = sanitize_key((string) $request->get_param('device_id'));

        if (!$deviceId) {
            return new WP_Error(
                'lmfwc_rest_data_error',
                __('The device_id parameter is required.', 'license-manager-for-woocommerce'),
                array('status' => 400)
            );
        }

        $userId  = get_current_user_id();
        $devices = $this->getDevices($userId);
        $now     = current_time('mysql', true);
        $current = isset($devices[$deviceId]) && is_array($devices[$deviceId]) ? $devices[$deviceId] : array();
        $keyId   = $this->getCurrentApiKeyId();

        $pushToken = $this->sanitizePushToken($request, $current);

        $devices[$deviceId] = array(
            'id'              => $deviceId,
            'api_key_id'      => $keyId ?: absint($current['api_key_id'] ?? 0),
            'name'            => sanitize_text_field((string) $request->get_param('name')),
            'platform'        => sanitize_text_field((string) $request->get_param('platform')),
            'model'           => sanitize_text_field((string) $request->get_param('model')),
            'os_version'      => sanitize_text_field((string) $request->get_param('os_version')),
            'app_version'     => sanitize_text_field((string) $request->get_param('app_version')),
            'expo_push_token' => $pushToken,
            'connected_at'    => !empty($current['connected_at']) ? $current['connected_at'] : $now,
            'last_seen'       => $now,
        );

        update_user_meta($userId, self::DEVICES_META, $devices);

        if ($keyId) {
            $this->savePendingKeys(
                $userId,
                array_values(array_filter($this->getPendingKeys($userId), function ($item) use ($keyId) {
                    return absint($item['id'] ?? 0) !== $keyId;
                }))
            );
        }

        return $this->response(
            true,
            array(
                'device'  => $devices[$deviceId],
                'devices' => $this->getDeviceList($userId),
            ),
            200,
            $this->rest_base . '/devices'
        );
    }

    /**
     * Removes a registered device (app logout / admin "remove").
     *
     * @return \WP_REST_Response|WP_Error
     */
    public function removeDevice(WP_REST_Request $request)
    {
        if (!$this->permissionCheck('license', 'delete')) {
            return new WP_Error(
                'lmfwc_rest_cannot_delete',
                __('Sorry, you cannot delete this resource.', 'license-manager-for-woocommerce'),
                array('status' => $this->authorizationRequiredCode())
            );
        }

        $deviceId = sanitize_key((string) $request->get_param('device_id'));
        $userId   = get_current_user_id();
        $devices  = $this->getDevices($userId);
        $removed  = isset($devices[$deviceId]) && is_array($devices[$deviceId]) ? $devices[$deviceId] : array();

        unset($devices[$deviceId]);

        if ($devices) {
            update_user_meta($userId, self::DEVICES_META, $devices);
        } else {
            delete_user_meta($userId, self::DEVICES_META);
        }

        $keyId = absint($removed['api_key_id'] ?? 0);
        if (!$keyId && preg_match('/^paired-key-(\d+)$/', $deviceId, $matches)) {
            $keyId = absint($matches[1]);
        }

        if ($keyId) {
            $stillUsed = false;
            foreach ($devices as $device) {
                if (absint($device['api_key_id'] ?? 0) === $keyId) {
                    $stillUsed = true;
                    break;
                }
            }

            if (!$stillUsed) {
                $this->deletePairingKey($userId, $keyId);
            }
        }

        return $this->response(
            true,
            array('devices' => $this->getDeviceList($userId)),
            200,
            $this->rest_base . '/devices'
        );
    }

    /**
     * @param string $token
     *
     * @return bool
     */
    public static function isValidExpoPushToken($token)
    {
        return (bool) preg_match('/^ExponentPushToken\[[A-Za-z0-9_-]+\]$/', $token)
            || (bool) preg_match('/^[A-Za-z0-9_-]{16,}$/', $token);
    }

    /**
     * @param WP_REST_Request $request
     * @param array           $current
     *
     * @return string
     */
    private function sanitizePushToken(WP_REST_Request $request, array $current)
    {
        $candidates = array(
            $request->get_param('expo_push_token'),
            $request->get_param('push_token'),
            $request->get_param('expoPushToken'),
            $request->get_param('notification_token'),
        );

        foreach ($candidates as $candidate) {
            $token = sanitize_text_field((string) $candidate);
            if ($token !== '') {
                return $token;
            }
        }

        return sanitize_text_field((string) ($current['expo_push_token'] ?? $current['push_token'] ?? ''));
    }
}
