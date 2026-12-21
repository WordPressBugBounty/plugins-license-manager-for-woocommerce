<?php

namespace LicenseManagerForWooCommerce\Abstracts;

use LicenseManagerForWooCommerce\Enums\LicenseStatus;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;

defined('ABSPATH') || exit;

class RestController extends WP_REST_Controller {

	/**
	 * Returns a structured response object for the API.
	 *
	 * @param bool   $success Indicates whether the request was successful or not
	 * @param array  $data    Contains the response data
	 * @param int    $code    Contains the response HTTP status code
	 * @param string $route   Contains the request route name
	 *
	 * @return WP_REST_Response
	 */
	protected function response( $success, $data, $code = 200, $route = '' ) {
	   $request_method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';

	   return new WP_REST_Response(
		  array(
			 'success' => $success,
			 /**
			  * Filter lmfwc_rest_api_pre_response
			  *
			  * @since 1.0
			  **/
			 'data'    => apply_filters( 'lmfwc_rest_api_pre_response', $data, $request_method, $route ),
		  ),
		  $code
	   );
	}



	/**
	 * Checks if the given string is a JSON object.
	 *
	 * @param string $string
	 * 
	 * @return bool
	 */
	protected function isJson( $string ) {
		json_decode($string);
		return ( json_last_error() === JSON_ERROR_NONE );
	}

	/**
	 * Checks whether a specific API route is enabled.
	 *
	 * @param array  $settings Plugin settings array
	 * @param string $routeId  Unique plugin API endpoint ID
	 *
	 * @return bool
	 */
	protected function isRouteEnabled( $settings, $routeId ) {
		// Keep routes available for older installations that predate the route
		// map; an explicitly saved false value still disables the route.
		if (!array_key_exists( 'lmfwc_enabled_api_routes', $settings )) {
			return true;
		}

		if (!array_key_exists( $routeId, $settings['lmfwc_enabled_api_routes'] )) {
			return true;
		}

		return (bool) $settings['lmfwc_enabled_api_routes'][$routeId];
	}

	/**
	 * Returns the default error for disabled routes.
	 *
	 * @return WP_Error
	 */
	protected function routeDisabledError($routeId = '') {
		return new WP_Error(
			'lmfwc_rest_route_disabled_error',
			sprintf('The REST API route%s is disabled via the plugin settings.', $routeId ? " ($routeId)" : ''),
			array( 'status' => 404 )
		);
	}

	/**
	 * Converts the passed status string to a valid enumerator value.
	 *
	 * @param string $enumerator
	 *
	 * @return int
	 */
	protected function getLicenseStatus( $enumerator ) {
		if ( is_numeric( $enumerator ) && in_array( (int) $enumerator, LicenseStatus::$status, true ) ) {
			return (int) $enumerator;
		}

		if ( is_string( $enumerator ) ) {
			$enumerator = strtolower( $enumerator );
			if ( array_key_exists( $enumerator, LicenseStatus::$values ) ) {
				return LicenseStatus::$values[ $enumerator ];
			}
		}

		return LicenseStatus::INACTIVE;
	}

	/**
	 * Callback method for the "permission_callback" argument of the
	 * "register_rest_route" method.
	 *
	 * @param WP_REST_Request $request
	 * @return bool|WP_Error
	 */
	public function permissionCallback( $request ) {
		/**
		* Filter lmfwc_rest_permission_callback
		* 
		* @since 1.0
		**/
		$error = apply_filters('lmfwc_rest_permission_callback', $request);

		if ($error instanceof WP_Error) {
			return $error;
		}

		if (current_user_can('manage_options')) {
			return true;
		}

		if (is_bool($error)) {
			return $error;
		}

		return new WP_Error(
			'lmfwc_rest_forbidden',
			__('Sorry, you are not allowed to access this resource.', 'license-manager-for-woocommerce'),
			array('status' => $this->authorizationRequiredCode())
		);
	}

	/**
	 * Checks if the current user can access the requested route.
	 *
	 * @param string $object  "license" or "generator"
	 * @param string $context "read", "edit", "create", "delete", or "batch"
	 *
	 * @return bool
	 */
	protected function permissionCheck( $object, $context = 'read' ) {
		$objects = array(
			'license'     => 'manage_options',
			'generator'   => 'manage_options',
			'product'     => 'manage_options',
			'customer'    => 'manage_options',
			'application' => 'manage_options',
			'activation'  => 'manage_options',
			'api_log'     => 'manage_options',
		);

		$permission = current_user_can($objects[$object]);
		/**
		* Filter lmfwc_rest_check_permissions
		* 
		* @since 1.0
		**/
		return apply_filters('lmfwc_rest_check_permissions', $permission, $context, $object);
	}

	/**
	 * Returns a contextual HTTP error code for authorization failure.
	 *
	 * @return int
	 */
	protected function authorizationRequiredCode() {
		return is_user_logged_in() ? 403 : 401;
	}
}
