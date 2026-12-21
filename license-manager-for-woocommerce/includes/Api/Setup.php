<?php

namespace LicenseManagerForWooCommerce\Api;

defined('ABSPATH') || exit;

	class Setup
	{
    /**
     * Setup class constructor.
     */
    public function __construct()
    {
        // REST API was included starting WordPress 4.4.
        if (!class_exists('\WP_REST_Server')) {
            return;
        }

        // Init REST API routes.
        add_action('rest_api_init', array($this, 'registerRoutes'), 10);
        add_filter('lmfwc_rest_api_pre_response', array($this, 'preResponse'), 1, 3);

        // Dev-only CORS allow-list removed. Local tools can opt in with the filter
        // `lmfwc_rest_dev_cors_origins` (only honoured when WP_DEBUG is true).
        add_action('init', function () {
            if (!defined('WP_DEBUG') || !WP_DEBUG || !isset($_SERVER['HTTP_ORIGIN'])) {
                return;
            }

            $allowed_origins = (array) apply_filters('lmfwc_rest_dev_cors_origins', array());
            $origin          = esc_url_raw(wp_unslash($_SERVER['HTTP_ORIGIN']));
            if (!$allowed_origins || !in_array($origin, $allowed_origins, true)) {
                return;
            }

            header('Access-Control-Allow-Origin: ' . $origin);
            header('Access-Control-Allow-Methods: GET, POST, OPTIONS, PUT, DELETE');
            header('Access-Control-Allow-Credentials: true');
            header('Access-Control-Allow-Headers: Origin, Content-Type, Accept, Authorization, X-Requested-With');
            header('Vary: Origin');

            if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
                status_header(200);
                exit;
            }
        });
    }

    /**
     * Initializes the plugin API controllers.
     */
    public function registerRoutes()
    {
        $controllers = array(
            // REST API v2 controllers.
            '\LicenseManagerForWooCommerce\Api\V2\Licenses',
            '\LicenseManagerForWooCommerce\Api\V2\Generators',
            '\LicenseManagerForWooCommerce\Api\V2\Dashboard',
            '\LicenseManagerForWooCommerce\Api\V2\Activations',
            '\LicenseManagerForWooCommerce\Api\V2\AppSumo',
        );

        if (defined('LMFWC_ENABLE_MOBILE_APP') && LMFWC_ENABLE_MOBILE_APP) {
            $controllers[] = '\LicenseManagerForWooCommerce\Api\V2\MobileApp';
        }

        foreach ($controllers as $controller) {
            if (class_exists($controller)) {
                $instance = new $controller();
                if (method_exists($instance, 'register_routes')) {
                    $instance->register_routes();
                }
            }
        }
    }

    /**
     * Allows developers to modify API responses before they are sent.
     *
     * @param mixed  $data   Response data.
     * @param string $method HTTP method.
     * @param string $route  Route name.
     * @return mixed
     */
    public function preResponse($data, $method, $route)
    {
        return $data;
    }
}