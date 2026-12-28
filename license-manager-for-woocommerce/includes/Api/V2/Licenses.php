<?php
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Table names from $wpdb->prefix (trusted); $where built via $wpdb->prepare(). False positive on interpolated table name.

namespace LicenseManagerForWooCommerce\Api\V2;

use DateTime;
use DateTimeZone;
use Exception;
use LicenseManagerForWooCommerce\Abstracts\RestController as LMFWC_REST_Controller;
use LicenseManagerForWooCommerce\Enums\LicenseSource;
use LicenseManagerForWooCommerce\Enums\LicenseStatus;
use LicenseManagerForWooCommerce\Models\Resources\License as LicenseResourceModel;
use LicenseManagerForWooCommerce\Repositories\Resources\License as LicenseResourceRepository;
use LicenseManagerForWooCommerce\Repositories\Resources\Generator as GeneratorResourceRepository;
use LicenseManagerForWooCommerce\Repositories\Resources\LicenseActivations as ActivationsResourceRepository;
use LicenseManagerForWooCommerce\Enums\ActivationSource ;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined('ABSPATH') || exit;

class Licenses extends LMFWC_REST_Controller {

	/**
	 * Namespace
	 *
	 * @var string
	 */
	protected $namespace = 'lmfwc/v2';

	/**
	 * Rest_base
	 *
	 * @var string
	 */
	protected $rest_base = 'licenses';

	/**
	 * Settings
	 *
	 * @var array
	 */
	protected $settings = array();

	/**
	 * Licenses constructor.
	 */
	public function __construct() {
		$this->settings = (array) get_option('lmfwc_settings_general');
	}

	/**
	 * Register all the needed routes for this resource.
	 */
	public function register_routes() {  
		/**
		 * GET licenses
		 *
		 * Retrieves all the available licenses from the database.
		 */
		register_rest_route(
			$this->namespace, $this->rest_base, array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getLicenses' ),
					'permission_callback' => array( $this, 'permissionCallback' ),
				),
			)
		);

		/**
		 * POST licenses/bulk
		 *
		 * Creates multiple licenses in a single request.
		 */
		register_rest_route(
			$this->namespace, $this->rest_base . '/bulk', array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'bulkCreateLicenses' ),
					'permission_callback' => array( $this, 'permissionCallback' ),
				),
			)
		);

		/**
		 * GET licenses/{license_key}
		 *
		 * Retrieves a single licenses from the database.
		 */
		register_rest_route(
			$this->namespace, $this->rest_base . '/(?P<license_key>[\w-]+)', array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getLicense' ),
					'permission_callback' => array( $this, 'permissionCallback' ),
					'args'                => array(
						'license_key' => array(
							'description' => 'License Key',
							'type'        => 'string',
						),
					),
				),
			)
		);

		// custom client requirement api
        register_rest_route(
            $this->namespace, $this->rest_base . '/order' , array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array($this, 'getLicensesOrderRelated'),
                    'permission_callback' => array($this, 'permissionCallback')
                )
            )
        );
        // custom client requirement api
        register_rest_route(
            $this->namespace, $this->rest_base . '/order/(?P<order_id>[\w-]+)', array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array($this, 'getLicenseByOrder'),
                    'permission_callback' => array($this, 'permissionCallback'),
                    'args'                => array(
                        'order_id' => array(
                            'description' => 'License Key',
                            'type'        => 'string',
                        )
                    )
                )
            )
        );


		/**
		 * POST licenses
		 *
		 * Creates a new license in the database
		 */
		register_rest_route(
			$this->namespace, $this->rest_base, array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'createLicense' ),
					'permission_callback' => array( $this, 'permissionCallback' ),
				),
			)
		);

		/**
		 * PUT licenses/{license_key}
		 *
		 * Updates an already existing license in the database
		 */
		register_rest_route(
			$this->namespace, $this->rest_base . '/(?P<license_key>[\w-]+)', array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'updateLicense' ),
					'permission_callback' => array( $this, 'permissionCallback' ),
					'args'                => array(
						'license_key' => array(
							'description' => 'License Key',
							'type'        => 'string',
						),
					),
				),
			)
		);


		/**
		 * POST licenses/bulk/delete
		 *
		 * Deletes multiple licenses in a single request
		 */
		register_rest_route(
			$this->namespace, $this->rest_base . '/bulk/delete', array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'bulkDeleteLicenses' ),
					'permission_callback' => array( $this, 'permissionCallback' ),
				),
			)
		);

		/**
		 * POST licenses/bulk/activate
		 *
		 * Activates multiple licenses in a single request
		 */
		register_rest_route(
			$this->namespace, $this->rest_base . '/bulk/activate', array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'bulkActivateLicenses' ),
					'permission_callback' => array( $this, 'permissionCallback' ),
				),
			)
		);

		/**
		 * POST licenses/bulk/deactivate
		 *
		 * Deactivates multiple licenses in a single request
		 */
		register_rest_route(
			$this->namespace, $this->rest_base . '/bulk/deactivate', array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'bulkDeactivateLicenses' ),
					'permission_callback' => array( $this, 'permissionCallback' ),
				),
			)
		);

		/**
		 * POST licenses/bulk/update-status
		 *
		 * Updates the status of multiple licenses in a single request (sold/delivered)
		 */
		register_rest_route(
			$this->namespace, $this->rest_base . '/bulk/update-status', array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'bulkUpdateLicenseStatus' ),
					'permission_callback' => array( $this, 'permissionCallback' ),
				),
			)
		);

		/**
		 * DELETE licenses/{license_key}
		 *
		 * Deletes an existing license in the database
		 */
		register_rest_route(
			$this->namespace, $this->rest_base . '/(?P<license_key>[\w-]+)', array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'deleteLicense' ),
					'permission_callback' => array( $this, 'permissionCallback' ),
					'args'                => array(
						'license_key' => array(
							'description' => 'License Key',
							'type'        => 'string',
						),
					),
				),
			)
		);

		/**
		 * GET licenses/activate/{license_key}
		 *
		 * Activates a license key
		 */
		register_rest_route(
			$this->namespace, $this->rest_base . '/activate/(?P<license_key>[\w-]+)', array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'activateLicense' ),
					'permission_callback' => array( $this, 'permissionCallback' ),
					'args'                => array(
						'license_key' => array(
							'description' => 'License Key',
							'type'        => 'string',
						),
					),
				),
			)
		);

		/**
		 * GET licenses/deactivate/{license_key}
		 *
		 * Deactivates a license key
		 */
		register_rest_route(
			$this->namespace, $this->rest_base . '/deactivate/(?P<license_key>[\w-]+)', array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'deactivateLicense' ),
					'permission_callback' => array( $this, 'permissionCallback' ),
					'args'                => array(
						'license_key' => array(
							'description' => 'License Key',
							'type'        => 'string',
						),
						'token' => array(
							'description' => 'Activation Token',
							'type'        => 'string',
						),
					),
				),
			)
		);

		/**
		 * GET licenses/validate/{license_key}
		 *
		 * Validates a license key
		 */
		register_rest_route(
			$this->namespace, $this->rest_base . '/validate/(?P<license_key>[\w-]+)', array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'validateLicense' ),
					'permission_callback' => array( $this, 'permissionCallback' ),
					'args'                => array(
						'license_key' => array(
							'description' => 'License Key',
							'type'        => 'string',
						),
					),
				),
			)
		);
	}

	/**
	 * Callback for the GET licenses route. Retrieves all license keys from the database.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	/**
	 * Callback for the GET licenses route. Retrieves all license keys from the database.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function getLicenses( WP_REST_Request $request ) {
		if (!$this->isRouteEnabled($this->settings, '010')) {
			return $this->routeDisabledError('010');
		}

		if (!$this->permissionCheck('license', 'read')) {
			return new WP_Error(
				'lmfwc_rest_cannot_view',
				__('Sorry, you cannot list resources.', 'license-manager-for-woocommerce'),
				array(
					'status' => $this->authorizationRequiredCode(),
				)
			);
		}

		$status_filter = $request->get_param('status');
		$status_map = array('sold' => 1, 'delivered' => 2, 'active' => 3, 'inactive' => 4);
		$query = array();
		if ($status_filter && isset($status_map[$status_filter])) {
			$query['status'] = $status_map[$status_filter];
		}

		// The React admin sends lmfwc_admin=1 (or the legacy per_page=-1) and gets
		// the structured shape with counts. Public clients keep the 3.0.20 list shape.
		$adminList = (int) $request->get_param('per_page') === -1
			|| (bool) $request->get_param('lmfwc_admin');
		$hasPaging = null !== $request->get_param('page') || null !== $request->get_param('per_page');
		
		$search_term = $request->get_param('search');
		$order_id_filter = $request->get_param('order_id');
		$product_id_filter = $request->get_param('product_id');

		try {
			$repo = LicenseResourceRepository::instance();
			global $wpdb;
			$table = $repo->getTable();
			$where = "1=1";
 
			if (isset($query['status'])) $where .= $wpdb->prepare(" AND status = %d", $query['status']);
			if ($order_id_filter) $where .= $wpdb->prepare(" AND order_id LIKE %s", '%' . $wpdb->esc_like($order_id_filter) . '%');
			if ($product_id_filter) $where .= $wpdb->prepare(" AND product_id = %d", $product_id_filter);
			if ($search_term) {
				// license_key is encrypted and the table has no user_email column:
				// match the exact key by hash, the customer by email/login, or a numeric id.
				$search_term = trim((string) $search_term);
				$or = array($wpdb->prepare('hash = %s', apply_filters('lmfwc_hash', $search_term)));
				$userIds = get_users(array(
					'search'         => '*' . $search_term . '*',
					'search_columns' => array('user_email', 'user_login', 'display_name'),
					'fields'         => 'ID',
					'number'         => 200,
				));
				if ($userIds) {
					$or[] = 'user_id IN (' . implode(',', array_map('absint', $userIds)) . ')';
				}
				if (ctype_digit($search_term)) {
					$or[] = $wpdb->prepare('id = %d OR order_id = %d', $search_term, $search_term);
				}
				$where .= ' AND (' . implode(' OR ', $or) . ')';
			}

			// Public v2 list keeps the 3.0.20 order (oldest first). React admin wants newest first.
			$order = $adminList ? 'DESC' : 'ASC';
			$total_records = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE {$where}");

			$counts = array(
				'all'       => (int) $repo->count(),
				'sold'      => (int) $repo->countBy(array('status' => 1)),
				'delivered' => (int) $repo->countBy(array('status' => 2)),
				'active'    => (int) $repo->countBy(array('status' => 3)),
				'inactive'  => (int) $repo->countBy(array('status' => 4))
			);

			$limitSql = '';
			$adminPerPage = (int) $request->get_param('per_page');
			$adminPage    = max(1, (int) $request->get_param('page'));
			$page         = max(1, (int) $request->get_param('page'));
			$perPage      = 100;

			if ($adminList) {
				if ($adminPerPage > 0) {
					$offset   = ($adminPage - 1) * $adminPerPage;
					$limitSql = $wpdb->prepare(' LIMIT %d OFFSET %d', $adminPerPage, $offset);
				} else {
					// Legacy admin clients that send per_page=-1 still receive every row.
					$adminPage    = 1;
					$adminPerPage = $total_records;
				}
			} elseif ($hasPaging) {
				$requestedPerPage = (int) $request->get_param('per_page');
				$perPage = $requestedPerPage < 1 ? 100 : min(100, $requestedPerPage);
				$offset  = ($page - 1) * $perPage;
				$limitSql = $wpdb->prepare(' LIMIT %d OFFSET %d', $perPage, $offset);
			}

			$results = $wpdb->get_results("SELECT * FROM {$table} WHERE {$where} ORDER BY id {$order}{$limitSql}");

			$licenses = array();
			if ($results) {
				$modelClass = $repo->getModel();
				foreach ($results as $row) {
					$licenses[] = new $modelClass($row);
				}
			}
		} catch (Exception $e) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				$e->getMessage(),
				array( 'status' => 500 )
			);
		}

		$hasFilter = $search_term || isset($query['status']) || $order_id_filter || $product_id_filter;

		if ($total_records === 0) {
			if (!$adminList && $hasFilter) {
				// Filtered search with no match: empty list, not an error.
				return $this->response(true, array(), 200, 'v2/licenses');
			}

			if (!$adminList) {
				return new WP_Error(
					'lmfwc_rest_data_error',
					'No License Keys available',
					array( 'status' => 404 )
				);
			}

			return $this->response(true, array(
				'licenses' => array(),
				'counts' => $counts,
				'pagination' => array(
					'total_records' => 0,
					'total_pages'   => 0,
					'current_page'  => 1,
					'per_page'      => 0
				)
			), 200, 'v2/licenses');
		}

		$response = array();
		$license_ids = array();
		foreach ($licenses as $license) {
			$license_ids[] = $license->getId();
		}

		$activations_by_license = array();
		if ($license_ids) {
			// Only load activations for the rows on this page.
			$all_activations = ActivationsResourceRepository::instance()->findAllBy(array(
				'license_id' => $license_ids
			));

			if ($all_activations) {
				foreach ($all_activations as $activation) {
					$activations_by_license[$activation->getLicenseId()][] = $activation->toArray();
				}
			}
		}

		foreach ($licenses as $license) {
			$license_id = $license->getId();
			$activationData = isset($activations_by_license[$license_id]) ? $activations_by_license[$license_id] : array();

			$licenseData = $this->prepareLicenseData($license);
			$licenseData['activationData'] = $activationData;
			$response[] = $licenseData;
		}

		if ($adminList) {
			$totalPages = ($adminPerPage > 0) ? (int) ceil($total_records / $adminPerPage) : 1;

			$result = array(
				'licenses' => $response,
				'counts'   => $counts,
				'pagination' => array(
					'total_records' => $total_records,
					'total_pages'   => $totalPages,
					'current_page'  => $adminPage,
					'per_page'      => $adminPerPage
				)
			);

			do_action( 'lmfwc_web_hook_triger', 'lmfwc_list_license', $result );
			return $this->response(true, $result, 200, 'v2/licenses');
		}

		if (!$hasPaging) {
			// 3.0.20 behaviour: no paging params means every license, oldest first.
			do_action( 'lmfwc_web_hook_triger', 'lmfwc_list_license', $response );
			$restResponse = $this->response(true, $response, 200, 'v2/licenses');
			$restResponse->header('X-WP-Total', (string) $total_records);
			$restResponse->header('X-WP-TotalPages', '1');
			return $restResponse;
		}

		do_action( 'lmfwc_web_hook_triger', 'lmfwc_list_license', $response );
		$restResponse = $this->response(true, $response, 200, 'v2/licenses');
		$restResponse->header('X-WP-Total', (string) $total_records);
		$restResponse->header('X-WP-TotalPages', (string) max(1, (int) ceil($total_records / $perPage)));

		return $restResponse;
	}

	/**
	 * Callback for the GET licenses/{license_key} route. Retrieves a single license key from the database.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function getLicense( WP_REST_Request $request ) {
		if (!$this->isRouteEnabled($this->settings, '011')) {
			return $this->routeDisabledError('011');
		}

		if (!$this->permissionCheck('license', 'read')) {
			return new WP_Error(
				'lmfwc_rest_cannot_view',
				__('Sorry, you cannot view this resource.', 'license-manager-for-woocommerce'),
				array(
					'status' => $this->authorizationRequiredCode(),
				)
			);
		}

		$licenseKey = sanitize_text_field($request->get_param('license_key'));

		if (!$licenseKey) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				'License Key ID invalid.',
				array( 'status' => 404 )
			);
		}

		try {
		$license = lmfwc_get_license($licenseKey);

			if (!$license && is_numeric($licenseKey)) {
				$license = LicenseResourceRepository::instance()->find($licenseKey);
			}

			if (!$license) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				sprintf(
					'License Key: %s could not be found.',
					$licenseKey
				),
				array( 'status' => 404 )
			);
			}
			$activations = ActivationsResourceRepository::instance()->findAllBy(
				array(
					'license_id' => $license->getId(),
				)
			);
			foreach ( $activations as $activation_data) {
				$activation[] = $activation_data->toArray();
			}
		} catch (Exception $e) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				$e->getMessage(),
				array( 'status' => 404 )
			);
		}

		if (!$license) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				sprintf(
					'License Key: %s could not be found.',
					$licenseKey
				),
				array( 'status' => 404 )
			);
		}

		$licenseData = $this->prepareLicenseData($license);

		$activation = !empty($activation) ? $activation : array();
		if ( $activation ) {
			$licenseData['activationData'] = $activation;
		}

		return $this->response(true, $licenseData, 200, 'v2/licenses/{license_key}');
	}
// custom client requirement api
    public function getLicensesOrderRelated()
    {

        if (!$this->isRouteEnabled($this->settings, '010')) {
            return $this->routeDisabledError();
        }

        if (!$this->permissionCheck('license', 'read')) {
            return new WP_Error(
                'lmfwc_rest_cannot_view',
                __('Sorry, you cannot list resources.', 'license-manager-for-woocommerce'),
                array(
                    'status' => $this->authorizationRequiredCode()
                )
            );
        }

        try {
            /** @var LicenseResourceModel[] $licenses */
            $licenses = LicenseResourceRepository::instance()->findAll();
        } catch (Exception $e) {
            return new WP_Error(
                'lmfwc_rest_data_error',
                $e->getMessage(),
                array('status' => 404)
            );
        }

        if (!$licenses) {
            return new WP_Error(
                'lmfwc_rest_data_error',
                'No License Keys available',
                array('status' => 404)
            );
        }

        $response = array();

        /** @var LicenseResourceModel $license */
        foreach ($licenses as $license) {
            if (empty($license->getOrderId())) {
                continue;
            }
            
            $licenseData = $this->prepareLicenseData($license);

            $activations = ActivationsResourceRepository::instance()->findAllBy(
                array(
                    'license_id' => $license->getId()
                )
            );

            $activationData = array();

            foreach ($activations as $activation_data) {
                $activationData[] = $activation_data->toArray();
            }

            $licenseData['activationData'] = $activationData;

            $response[] = $licenseData;
        }

        return $this->response(true, $response, 200, 'v2/licenses/order');
    }
    // custom client requirement api
    public function getLicenseByOrder($request)
    {

        if (!$this->isRouteEnabled($this->settings, '010')) {
            return $this->routeDisabledError();
        }

        if (!$this->permissionCheck('license', 'read')) {
            return new WP_Error(
                'lmfwc_rest_cannot_view',
                __('Sorry, you cannot list resources.', 'license-manager-for-woocommerce'),
                array(
                    'status' => $this->authorizationRequiredCode()
                )
            );
        }
        $order_id = sanitize_text_field($request->get_param('order_id'));

        try {
            /** @var LicenseResourceModel[] $licenses */
            $license = LicenseResourceRepository::instance()->findby(
                array(
                    'order_id' => $order_id
                )
            );

        } catch (Exception $e) {
            return new WP_Error(
                'lmfwc_rest_data_error',
                $e->getMessage(),
                array('status' => 404)
            );
        }

        if (!$license) {
            return new WP_Error(
                'lmfwc_rest_data_error',
                'No License Keys available',
                array('status' => 404)
            );
        }

        $response = array();

       $activations = ActivationsResourceRepository::instance()->findAllBy(
            array(
                'license_id' => $license->getId()
            )
        );
        $activation = array();
        foreach( $activations as $activation_data){
            $activation[] = $activation_data->toArray();
        }
        $licenseData = $this->prepareLicenseData($license);

        $licenseData['activationData'] = $activation;

        return $this->response(true, $licenseData, 200, 'v2/licenses/order/{order_id}');
    }
	/**
	 * Callback for the POST licenses route. Creates a new license key in the
	 * database.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function createLicense( WP_REST_Request $request ) { 
		if (!$this->isRouteEnabled($this->settings, '012')) {
			return $this->routeDisabledError();
		}

		if (!$this->permissionCheck('license', 'create')) {
			return new WP_Error(
				'lmfwc_rest_cannot_create',
				__('Sorry, you are not allowed to create resources.', 'license-manager-for-woocommerce'),
				array(
					'status' => $this->authorizationRequiredCode(),
				)
			);
		}

		$body = $request->get_params();

		$orderId           = isset($body['order_id'])            ? absint($body['order_id'])                 : null;
		$productId         = isset($body['product_id'])          ? absint($body['product_id'])               : null;
		$userId            = isset($body['user_id'])             ? absint($body['user_id'])                  : null;
		$licenseKey        = isset($body['license_key'])         ? sanitize_text_field($body['license_key']) : null;
		$validFor          = isset($body['valid_for'])           ? absint($body['valid_for'])                : null;
		$validFor          = $validFor                           ? $validFor                                 : null;
		$expiresAt         = isset($body['expires_at'])          ? sanitize_text_field($body['expires_at'])  : null;
		$timesActivatedMax = isset($body['times_activated_max']) ? absint($body['times_activated_max'])      : null;
		$statusEnum        = isset($body['status'])              ? sanitize_text_field($body['status'])      : null;
		$status            = null;

		// Check if current user is admin
		$isAdmin = is_user_logged_in() && current_user_can('manage_options');
		
		// Validate Product ID (only for non-admin REST API consumers)
		if (null !== $productId) {
			$product = wc_get_product($productId);
			if (!$product && !$isAdmin) {
				return new WP_Error(
					'lmfwc_rest_data_error',
					__( 'Product ID is invalid.', 'license-manager-for-woocommerce' ),
					array( 'status' => 404 )
				);
			}
		}
		
		// Validate User ID (only for non-admin REST API consumers)
		if (null !== $userId) {
			$user_data = get_userdata($userId);
			if (!$user_data && !$isAdmin) {
				return new WP_Error(
					'lmfwc_rest_data_error',
					__('User ID is invalid.', 'license-manager-for-woocommerce'),
					array( 'status' => 404 )
				);
			}
		}
		
		// Validate License Key (auto-generate for admin, required for REST API consumers)
		if (!$licenseKey) {
			if ($isAdmin) {
				// Auto-generate license key for admin users
				$defaultGenerators = GeneratorResourceRepository::instance()->findAllPaginated(1, 1);
				$defaultGenerator = !empty($defaultGenerators) ? reset($defaultGenerators) : null;
				$generated = $defaultGenerator
					? apply_filters('lmfwc_generate_license_keys', 1, $defaultGenerator)
					: array();
				$licenseKey = (!empty($generated) && is_array($generated)) ? reset($generated) : null;

				if (!$licenseKey) {
					return new WP_Error(
						'lmfwc_rest_data_error',
						'Failed to auto-generate a license key. Please create a generator or provide a key manually.',
						array( 'status' => 500 )
					);
				}
			} else {
				// For REST API consumers, license key is required
				return new WP_Error(
					'lmfwc_rest_data_error',
					'License key is required.',
					array( 'status' => 404 )
				);
			}
		}
		/**
		* Filter lmfwc_duplicate
		* 
		* @since 1.0
		**/
		if ($licenseKey && preg_match('/\s/', $licenseKey)) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				__('Spaces are not allowed in a license key.', 'license-manager-for-woocommerce'),
				array( 'status' => 400 )
			);
		}

		if (apply_filters('lmfwc_duplicate', $licenseKey)) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				'This license key already exists.',
				array( 'status' => 404 )
			);
		}

		$status = $this->getLicenseStatus($statusEnum);

		if ($expiresAt && $expiresAt !== '0000-00-00 00:00:00') {
			try {
				$expiresAtDateTime = new \DateTime($expiresAt);
				$expiresAt = $expiresAtDateTime->format('Y-m-d H:i:s');
				$validFor  = null;
			} catch (\Exception $e) {
				return new WP_Error(
					'lmfwc_rest_data_error',
					$e->getMessage(),
					array( 'status' => 404 )
				);
			}
		} elseif ($validFor && intval($validFor) > 0) {
			$expiresAt = null;
		}

		try {
			/**
		 *  LicenseResourceRepository insert license
		 * 
		 * @var LicenseResourceRepository $license 
		**/
		$license = LicenseResourceRepository::instance()->insert( 
				array(
					'order_id'            => $orderId,
					'product_id'          => $productId,
					'user_id'             => $userId,
					/**
					* Filter lmfwc_encrypt
					* 
					* @since 1.0
					**/
					'license_key'         => apply_filters('lmfwc_encrypt', $licenseKey),
					/**
					* Filter lmfwc_hash
					* 
					* @since 1.0
					**/
					'hash'                => apply_filters('lmfwc_hash', $licenseKey),
					'valid_for'           => $validFor,
					'expires_at'          => $expiresAt,
					'source'              => LicenseSource::API,
					'status'              => $status,
					'times_activated_max' => $timesActivatedMax,
				)
			);
			if ( ( null !== $expiresAt || null !== $validFor ) && null !== $orderId ) {
				if ( empty( $expiresAt ) ) {
					$expiresAt = lmfwc_convert_valid_for_to_expires_at( $validFor );
				}

				lmfwc_update_order_downloads_expiration( $expiresAt, $orderId );
			}
		} catch (Exception $e) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				$e->getMessage(),
				array( 'status' => 404 )
			);
		}

		if (!$license) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				'The license key could not be added to the database.',
				array( 'status' => 404 )
			);
		}

		// Update the stock
		if ($license->getProductId() !== null && $license->getStatus() === LicenseStatus::ACTIVE) {
			/**
			* Filter lmfwc_stock_increase
			* 
			* @since 1.0
			**/
			apply_filters('lmfwc_stock_increase', $license->getProductId());
		}

		$licenseData = $this->prepareLicenseData($license);
		do_action( 'lmfwc_web_hook_triger', 'lmfwc_add_license', $licenseData );
		return $this->response(true, $licenseData, 200, 'v2/licenses');
	}

	/**
	 * Callback for the POST licenses/bulk route. Creates multiple license keys in the database.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function bulkCreateLicenses( WP_REST_Request $request ) {
		if (!$this->isRouteEnabled($this->settings, '012')) {
			return $this->routeDisabledError();
		}

		if (!$this->permissionCheck('license', 'create')) {
			return new WP_Error(
				'lmfwc_rest_cannot_create',
				__('Sorry, you are not allowed to create resources.', 'license-manager-for-woocommerce'),
				array(
					'status' => $this->authorizationRequiredCode(),
				)
			);
		}

		$body = $request->get_params();
		$licensesData = isset($body['licenses']) ? $body['licenses'] : array();

		if (empty($licensesData) || !is_array($licensesData)) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				'No licenses data provided.',
				array( 'status' => 400 )
			);
		}

		$results = array(
			'success' => array(),
			'errors'  => array()
		);

		foreach ($licensesData as $data) {
			$licenseKey = isset($data['license_key']) ? sanitize_text_field($data['license_key']) : null;
			
			if (!$licenseKey) {
				$results['errors'][] = array(
					'license_key' => 'Unknown',
					'message'     => 'License key is missing.'
				);
				continue;
			}

			if (apply_filters('lmfwc_duplicate', $licenseKey)) {
				$results['errors'][] = array(
					'license_key' => $licenseKey,
					'message'     => 'This license key already exists.'
				);
				continue;
			}

			$orderId           = isset($data['order_id'])            ? absint($data['order_id'])                 : null;
			$productId         = isset($data['product_id'])          ? absint($data['product_id'])               : null;
			$userId            = isset($data['user_id'])             ? absint($data['user_id'])                  : null;
			$validFor          = isset($data['valid_for'])           ? absint($data['valid_for'])                : null;
			$expiresAt         = isset($data['expires_at'])          ? sanitize_text_field($data['expires_at'])  : null;
			$timesActivatedMax = isset($data['times_activated_max']) ? absint($data['times_activated_max'])      : null;
			$statusEnum        = isset($data['status'])              ? sanitize_text_field($data['status'])      : null;
			
			$status = $this->getLicenseStatus($statusEnum);

			if ($expiresAt && $expiresAt !== '0000-00-00 00:00:00') {
				try {
					$expiresAtDateTime = new \DateTime($expiresAt);
					$expiresAt = $expiresAtDateTime->format('Y-m-d H:i:s');
					$validFor  = null;
				} catch (\Exception $e) {
					$results['errors'][] = array(
						'license_key' => $licenseKey,
						'message'     => $e->getMessage()
					);
					continue;
				}
			} elseif ($validFor && intval($validFor) > 0) {
				$expiresAt = null;
			}

			try {
				$license = LicenseResourceRepository::instance()->insert( 
					array(
						'order_id'            => $orderId,
						'product_id'          => $productId,
						'user_id'             => $userId,
						'license_key'         => apply_filters('lmfwc_encrypt', $licenseKey),
						'hash'                => apply_filters('lmfwc_hash', $licenseKey),
						'valid_for'           => $validFor,
						'expires_at'          => $expiresAt,
						'source'              => LicenseSource::API,
						'status'              => $status,
						'times_activated_max' => $timesActivatedMax,
					)
				);

				if ($license) {
					if ( ( null !== $expiresAt || null !== $validFor ) && null !== $orderId ) {
						$exp = $expiresAt ? $expiresAt : lmfwc_convert_valid_for_to_expires_at( $validFor );
						lmfwc_update_order_downloads_expiration( $exp, $orderId );
					}

					if ($license->getProductId() !== null && $license->getStatus() === LicenseStatus::ACTIVE) {
						apply_filters('lmfwc_stock_increase', $license->getProductId());
					}

					$results['success'][] = $licenseKey;
				} else {
					$results['errors'][] = array(
						'license_key' => $licenseKey,
						'message'     => 'Failed to insert into database.'
					);
				}
			} catch (Exception $e) {
				$results['errors'][] = array(
					'license_key' => $licenseKey,
					'message'     => $e->getMessage()
				);
			}
		}

		return $this->response(true, $results, 200, 'v2/licenses/bulk');
	}

	public function getLicenseStatus($statusEnum) {
		$status = LicenseStatus::ACTIVE;
		switch ($statusEnum) {
			case 'sold':
			case '1':
			case 1:
				$status = LicenseStatus::SOLD;
				break;
			case 'delivered':
			case '2':
			case 2:
				$status = LicenseStatus::DELIVERED;
				break;
			case 'active':
			case '3':
			case 3:
				$status = LicenseStatus::ACTIVE;
				break;
			case 'inactive':
			case '4':
			case 4:
				$status = LicenseStatus::INACTIVE;
				break;
		}
		return $status;
	}

   /**
	 * Callback for the PUT licenses/{license_key} route. Updates an existing license key in the database.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function updateLicense( WP_REST_Request $request ) {
		if (!$this->isRouteEnabled($this->settings, '013')) {
			  return $this->routeDisabledError();
		}

		if (!$this->permissionCheck('license', 'edit')) {
			 return new WP_Error(
			'lmfwc_rest_cannot_edit',
			__('Sorry, you are not allowed to edit resources.', 'license-manager-for-woocommerce'),
			array(
				'status' => $this->authorizationRequiredCode(),
			   )
			 );
		}

	 $body      = null;
	 $urlParams = $request->get_url_params();

		if (!array_key_exists('license_key', $urlParams)) {
			return new WP_Error(
			'lmfwc_rest_data_error',
			'No license key was provided.',
			array( 'status' => 404 )
			);
		}

	 $licenseKey = sanitize_text_field($urlParams['license_key']);

		if (!$licenseKey) {
			return new WP_Error(
			'lmfwc_rest_data_error',
			'License Key invalid.',
			array( 'status' => 404 )
			);
		}

		if ($this->isJson($request->get_body())) {
			$body = json_decode($request->get_body());
		}

		// Validate basic parameters
		if (!$body) {
			return new WP_Error(
			'lmfwc_rest_data_error',
			'No parameters were provided.',
			array( 'status' => 404 )
			);
		}

	 
	 $license = lmfwc_get_license($licenseKey);

		if (!$license && is_numeric($licenseKey)) {
			$license = LicenseResourceRepository::instance()->find($licenseKey);
		}

		if (!$license) {
			  return new WP_Error(
			'lmfwc_rest_data_error',
			sprintf(
				'License Key: %s could not be found.',
				$licenseKey
			   ),
			   array( 'status' => 404 )
			  );
		}

	 $allowedFields = array(
		'order_id',
		'product_id',
		'user_id',
		'license_key',
		'expires_at',
		'valid_for',
		'status',
		'times_activated',
		'times_activated_max'
	 );

	 $updateData = array();
	 foreach ($allowedFields as $field) {
		 if (isset($body->$field)) {
			 $updateData[$field] = $body->$field;
		 }
	 }

		if (empty($updateData)) {
			 return new WP_Error(
			'lmfwc_rest_data_error',
			'No parameters were provided.',
			array( 'status' => 404 )
			 );
		}
	
		if (array_key_exists('license_key', $updateData)) {
			/**
			* Filter lmfwc_duplicate
			* 
			* @since 1.0
			**/
			if (apply_filters('lmfwc_duplicate', $updateData['license_key'], $license->getId())) {
				return new WP_Error(
				'lmfwc_rest_data_error',
				'This license key already exists.',
				array( 'status' => 404 )
				);
			}
			/**
			* Filter lmfwc_hash
			* 
			* @since 1.0
			**/
			$updateData['hash']        = apply_filters('lmfwc_hash', $updateData['license_key']);
			/**
			* Filter lmfwc_encrypt
			* 
			* @since 1.0
			**/
			$updateData['license_key'] = apply_filters('lmfwc_encrypt', $updateData['license_key']);
		}

		if (array_key_exists('status', $updateData)) {
			$updateData['status'] = $this->getLicenseStatus($updateData['status']);
		}

		if (array_key_exists('expires_at', $updateData)) {
			// Only clear valid_for if expires_at has a real date (not empty or default)
			if ($updateData['expires_at'] && $updateData['expires_at'] !== '0000-00-00 00:00:00') {
				$updateData['valid_for'] = null;
			}
		}

		if (array_key_exists('valid_for', $updateData)) {
			// Only clear expires_at if valid_for has a positive value
			if ($updateData['valid_for'] && intval($updateData['valid_for']) > 0) {
				$updateData['expires_at'] = null;
			}
		}

		// Update the stock
		if ($license->getProductId() !== null && $license->getStatus() === LicenseStatus::ACTIVE) {
			/**
			* Filter lmfwc_stock_decrease
			* 
			* @since 1.0
			**/
			apply_filters('lmfwc_stock_decrease', $license->getProductId());
		}

	 /**
	 *  LicenseResourceRepository update license
	 * 
	 * @var LicenseResourceRepository $license 
	**/
	 $updatedLicense = LicenseResourceRepository::instance()->update($license->getId(), $updateData);

		if (!$updatedLicense) {
			return new WP_Error(
			'lmfwc_rest_data_error',
			'The license key could not be updated.',
			array( 'status' => 404 )
			);
		}

		// Update the stock
		if ($updatedLicense->getProductId() !== null && $updatedLicense->getStatus() === LicenseStatus::ACTIVE) {
			/**
			* Filter lmfwc_stock_increase
			* 
			* @since 1.0
			**/
			apply_filters('lmfwc_stock_increase', $updatedLicense->getProductId());
		}

	 $licenseData = $this->prepareLicenseData($updatedLicense);
	 do_action( 'lmfwc_web_hook_triger', 'lmfwc_update_license', $licenseData );
	 return $this->response(true, $licenseData, 200, 'v2/licenses/{license_key}');
	}

	/**
	 * Callback for the DELETE licenses/{license_key} route. Deletes an existing license key in the database.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function deleteLicense( WP_REST_Request $request ) {
		if (!$this->isRouteEnabled($this->settings, '014')) {
			return $this->routeDisabledError();
		}

		if (!$this->permissionCheck('license', 'delete')) {
			return new WP_Error(
				'lmfwc_rest_cannot_view',
				__('Sorry, you cannot delete.', 'license-manager-for-woocommerce'),
				array(
					'status' => $this->authorizationRequiredCode(),
				)
			);
		}
		$urlParams = $request->get_url_params();

		$licenseKey = isset( $urlParams['license_key'] ) ? sanitize_text_field( $urlParams['license_key'] ) : '';
		$oldLicense = lmfwc_get_license($licenseKey);
		
		if (!$oldLicense && is_numeric($licenseKey)) {
			$oldLicense = LicenseResourceRepository::instance()->find($licenseKey);
		}

		if ( $oldLicense ) {
					   // Update the stock
			if ( $oldLicense && $oldLicense->getProductId() !== null && $oldLicense->getStatus() === LicenseStatus::ACTIVE ) {
				/**
				* Filter lmfwc_stock_decrease
				* 
				* @since 1.0
				**/
				apply_filters('lmfwc_stock_decrease', $oldLicense->getProductId());
			}
			$activations = ActivationsResourceRepository::instance()->findAllBy(
				array(
					'license_id' => $oldLicense->getId(),
				)
			);
		}
		
		foreach ( $activations as $activation ) {

			/**
			 *  ActivationsResourceRepository delete Activation
			 * 
			 * @var ActivationsResourceRepository $oldActivation 
			**/
			$oldActivation = ActivationsResourceRepository::instance()->deleteBy(
				array(
					'id' => $activation->getId(),
				)
				
			);
		}

		$license = LicenseResourceRepository::instance()->deleteBy(
			array(
				'hash' => $oldLicense ? $oldLicense->getHash() : apply_filters('lmfwc_hash', $licenseKey ),
			)
		);

		if (!$license) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				'The license key could not be found or deleted.',
				array( 'status' => 404 )
			);
		}
		do_action( 'lmfwc_web_hook_triger', 'lmfwc_delete_license', $license );
		return $this->response( true, array(), 200, 'v2/licenses/{license_key}' );
	}

	/**
	 * Callback for the DELETE licenses/bulk-delete route. Deletes multiple licenses in the database.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function bulkDeleteLicenses( WP_REST_Request $request ) {
		if (!$this->isRouteEnabled($this->settings, '014')) {
			return $this->routeDisabledError();
		}

		if (!$this->permissionCheck('license', 'delete')) {
			return new WP_Error(
				'lmfwc_rest_cannot_view',
				__('Sorry, you cannot delete resources.', 'license-manager-for-woocommerce'),
				array(
					'status' => $this->authorizationRequiredCode(),
				)
			);
		}

		$ids = $request->get_param('ids');
		if (!is_array($ids) || empty($ids)) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				'No license IDs provided.',
				array( 'status' => 400 )
			);
		}

		$repo = LicenseResourceRepository::instance();
		$activationRepo = ActivationsResourceRepository::instance();
		$deletedCount = 0;

		foreach ($ids as $id) {
			$license = null;
			// Try finding by ID first
			if (is_numeric($id)) {
				$license = $repo->find($id);
			}
			// If not found, try finding by key/hash
			if (!$license) {
				$license = lmfwc_get_license($id);
			}

			if ($license) {
				// Stock Management
				if ($license->getProductId() !== null && $license->getStatus() === LicenseStatus::ACTIVE) {
					apply_filters('lmfwc_stock_decrease', $license->getProductId());
				}

				// Delete Activations
				$activations = $activationRepo->findAllBy(array('license_id' => $license->getId()));
				if ($activations) {
					foreach ($activations as $activation) {
						$activationRepo->deleteBy(array('id' => $activation->getId()));
					}
				}

				// Delete License
				if ($repo->deleteBy(array('id' => $license->getId()))) {
					$deletedCount++;
					do_action('lmfwc_web_hook_triger', 'lmfwc_delete_license', $license);
				}
			}
		}

		return $this->response(true, array('deleted_count' => $deletedCount), 200, 'v2/licenses/bulk-delete');
	}

	/**
	 * Callback for POST licenses/bulk/activate. Sets multiple licenses to Active (status=3).
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function bulkActivateLicenses( WP_REST_Request $request ) {
		if (!$this->permissionCheck('license', 'edit')) {
			return new WP_Error(
				'lmfwc_rest_cannot_edit',
				__('Sorry, you are not allowed to edit resources.', 'license-manager-for-woocommerce'),
				array( 'status' => $this->authorizationRequiredCode() )
			);
		}

		$ids = $request->get_param('ids');
		if (!is_array($ids) || empty($ids)) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				'No license IDs provided.',
				array( 'status' => 400 )
			);
		}

		$repo         = LicenseResourceRepository::instance();
		$updatedCount = 0;
		$updatedItems = array();

		foreach ($ids as $id) {
			$license = is_numeric($id) ? $repo->find($id) : lmfwc_get_license($id);
			if (!$license) continue;

			// update() returns false if wpdb->update returns 0 (no change) or on DB error.
			// We re-fetch after the call to always get the latest data.
			$repo->update($license->getId(), array('status' => LicenseStatus::ACTIVE));
			$refreshed = $repo->find($license->getId());
			if ($refreshed) {
				$updatedCount++;
				$updatedItems[] = $this->prepareLicenseData($refreshed);
				do_action('lmfwc_web_hook_triger', 'lmfwc_activate_license', $refreshed);
			}
		}

		return $this->response(true, array(
			'updated_count' => $updatedCount,
			'licenses'      => $updatedItems,
		), 200, 'v2/licenses/bulk/activate');
	}

	/**
	 * Callback for POST licenses/bulk/deactivate. Sets multiple licenses to Inactive (status=4).
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function bulkDeactivateLicenses( WP_REST_Request $request ) {
		if (!$this->permissionCheck('license', 'edit')) {
			return new WP_Error(
				'lmfwc_rest_cannot_edit',
				__('Sorry, you are not allowed to edit resources.', 'license-manager-for-woocommerce'),
				array( 'status' => $this->authorizationRequiredCode() )
			);
		}

		$ids = $request->get_param('ids');
		if (!is_array($ids) || empty($ids)) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				'No license IDs provided.',
				array( 'status' => 400 )
			);
		}

		$repo         = LicenseResourceRepository::instance();
		$updatedCount = 0;
		$updatedItems = array();

		foreach ($ids as $id) {
			$license = is_numeric($id) ? $repo->find($id) : lmfwc_get_license($id);
			if (!$license) continue;

			// Re-fetch after update to handle the no-op case (status already the same).
			$repo->update($license->getId(), array('status' => LicenseStatus::INACTIVE));
			$refreshed = $repo->find($license->getId());
			if ($refreshed) {
				$updatedCount++;
				$updatedItems[] = $this->prepareLicenseData($refreshed);
				do_action('lmfwc_web_hook_triger', 'lmfwc_deactivate_license', $refreshed);
			}
		}

		return $this->response(true, array(
			'updated_count' => $updatedCount,
			'licenses'      => $updatedItems,
		), 200, 'v2/licenses/bulk/deactivate');
	}

	/**
	 * Callback for POST licenses/bulk/update-status. Updates status of multiple licenses (sold=1, delivered=2).
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function bulkUpdateLicenseStatus( WP_REST_Request $request ) {
		if (!$this->permissionCheck('license', 'edit')) {
			return new WP_Error(
				'lmfwc_rest_cannot_edit',
				__('Sorry, you are not allowed to edit resources.', 'license-manager-for-woocommerce'),
				array( 'status' => $this->authorizationRequiredCode() )
			);
		}

		$ids    = $request->get_param('ids');
		$status = (int) $request->get_param('status'); // 1=sold, 2=delivered

		if (!is_array($ids) || empty($ids)) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				'No license IDs provided.',
				array( 'status' => 400 )
			);
		}

		if (!in_array($status, array(1, 2), true)) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				'Invalid status value. Use 1 (sold) or 2 (delivered).',
				array( 'status' => 400 )
			);
		}

		$repo         = LicenseResourceRepository::instance();
		$updatedCount = 0;
		$updatedItems = array();

		foreach ($ids as $id) {
			$license = is_numeric($id) ? $repo->find($id) : lmfwc_get_license($id);
			if (!$license) continue;

			// Re-fetch after update to handle the no-op case (status already the same).
			$repo->update($license->getId(), array('status' => $status));
			$refreshed = $repo->find($license->getId());
			if ($refreshed) {
				$updatedCount++;
				$updatedItems[] = $this->prepareLicenseData($refreshed);
				do_action('lmfwc_web_hook_triger', 'lmfwc_update_license', $refreshed);
			}
		}

		return $this->response(true, array(
			'updated_count' => $updatedCount,
			'licenses'      => $updatedItems,
		), 200, 'v2/licenses/bulk/update-status');
	}

	/**
	 * Callback for the GET licenses/activate/{license_key} route. This will activate a license key (if possible)
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function activateLicense( WP_REST_Request $request ) {
		if (!$this->isRouteEnabled($this->settings, '015')) {
			return $this->routeDisabledError();
		}

		if (!$this->permissionCheck('license', 'edit')) {
			return new WP_Error(
				'lmfwc_rest_cannot_edit',
				__('Sorry, you are not allowed to edit this resource.', 'license-manager-for-woocommerce'),
				array(
					'status' => $this->authorizationRequiredCode(),
				)
			);
		}

		$licenseKey = sanitize_text_field($request->get_param('license_key'));
		$activationLabel = $request->get_param('label');
		$activationToken = $request->get_param('token');
		$activationMeta  = is_array( $request->get_param('meta') ) ? $request->get_param('meta') : array();
		$args = array(
			'label' => $activationLabel,
			'meta'  => $activationMeta,
			'token' => $activationToken,
		);

		if (!$licenseKey) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				'License key is invalid.',
				array( 'status' => 404 )
			);
		}

		$licenseData = lmfwc_activate_license($licenseKey, $args );

		if ( !is_wp_error($licenseData) ) {
			$license = lmfwc_get_license($licenseKey);
			if ($license) {
				$enrichedData = $this->prepareLicenseData($license);
				$enrichedData['activationData'] = isset($licenseData['activationData']) ? $licenseData['activationData'] : array();
				$licenseData = $enrichedData;
			}

			do_action('lmfwc_web_hook_triger', 'lmfwc_activate_license', $licenseData);
		}

		return $this->response(true, $licenseData, 200, 'v2/licenses/activate/{license_key}');
	}

	/**
	 * Callback for the GET licenses/deactivate/{license_key} route. This will deactivate a license key (if possible)
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function deactivateLicense( WP_REST_Request $request ) {
		if (!$this->isRouteEnabled($this->settings, '016')) {
			return $this->routeDisabledError();
		}

		if (!$this->permissionCheck('license', 'edit')) {
			return new WP_Error(
				'lmfwc_rest_cannot_edit',
				__('Sorry, you are not allowed to edit this resource.', 'license-manager-for-woocommerce'),
				array(
					'status' => $this->authorizationRequiredCode(),
				)
			);
		}

		$licenseKey = sanitize_text_field($request->get_param('license_key'));
		

		$params = $request->get_params();
		$token = isset( $params['token'] ) ? sanitize_text_field( $params['token'] ) : '';
		$args = array( 
			'token' => $token, 
		);

		if ( empty( $licenseKey ) ) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				'License Key is invalid.',
				array( 'status' => 404 )
			);
		}

		
		$licenseData = lmfwc_deactivate_license( $licenseKey, $args );

		if ( !is_wp_error($licenseData) ) {
			$license = lmfwc_get_license($licenseKey);
			if ($license) {
				$enrichedData = $this->prepareLicenseData($license);
				$enrichedData['activationData'] = isset($licenseData['activationData']) ? $licenseData['activationData'] : array();
				$licenseData = $enrichedData;
			}

			do_action('lmfwc_web_hook_triger', 'lmfwc_deactivate_license', $licenseData);
		}
		
		return $this->response(true, $licenseData, 200, 'v2/licenses/deactivate/{license_key}');
	}

	/**
	 * Callback for the GET licenses/validate/{license_key} route. This check and verify the activation status of a
	 * given license key.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function validateLicense( WP_REST_Request $request ) {
		if (!$this->isRouteEnabled($this->settings, '017')) {
			return $this->routeDisabledError();
		}

		if (!$this->permissionCheck('license', 'read')) {
			return new WP_Error(
				'lmfwc_rest_cannot_view',
				__('Sorry, you cannot view this resource.', 'license-manager-for-woocommerce'),
				array(
					'status' => $this->authorizationRequiredCode(),
				)
			);
		}

		$urlParams = $request->get_url_params();
		$activationToken = $request->get_param('token');

		if (!array_key_exists('license_key', $urlParams)) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				'License key is invalid.',
				array( 'status' => 404 )
			);
		}

		$licenseKey = sanitize_text_field($urlParams['license_key']);

		if (!$licenseKey) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				'License key is invalid.',
				array( 'status' => 404 )
			);
		}

		$activationData = array();

		try {
			
			$license = lmfwc_get_license($licenseKey);
			if (!$license) {
				return new WP_Error(
					'lmfwc_rest_data_error',
					'License key is invalid.',
					array( 'status' => 404 )
				);
			}

			if ( $activationToken ) {
				$activation = ActivationsResourceRepository::instance()->findBy(
					array(
						'token' => $activationToken,
					)
				);

				if (!empty($activation)) {
					$activationData[] = $activation->toArray();
				}
			} else {
				$activations = ActivationsResourceRepository::instance()->findAllBy(
					array(
						'license_id' => $license->getId(),
					)
				);

				if ($activations) {
					foreach ( $activations as $activation_data) {
						$activationData[] = $activation_data->toArray();
					}
				}
			}
		} catch (Exception $e) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				$e->getMessage(),
				array( 'status' => 404 )
			);
		}

		if (!$license) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				sprintf(
					'License Key: %s could not be found.',
					$licenseKey
				),
				array( 'status' => 404 )
			);
		}

		$result = array(
			'timesActivated'       => intval($license->getTimesActivated()),
			'timesActivatedMax'    => intval($license->getTimesActivatedMax()),
			'remainingActivations' => intval($license->getTimesActivatedMax()) - intval($license->getTimesActivated()),
			// 3.0.20 returned null when the license has no activations.
			'activationData'       => $activationData ? $activationData : null,
		);
		do_action( 'lmfwc_web_hook_triger', 'validateLicense', $result );
		return $this->response(true, $result, 200, 'v2/licenses/validate/{license_key}');
	}

	/**
	 * Checks if the license has an expiry date and if it has expired already.
	 *
	 * @param LicenseResourceModel $license
	 * @return false|WP_Error
	 */
	private function hasLicenseExpired( $license ) {
		$expiresAt = $license->getExpiresAt();
		if ( $expiresAt ) {
			try {
				$dateExpiresAt = new DateTime($expiresAt);
				$dateNow = new DateTime('now', new DateTimeZone('UTC'));
			} catch (Exception $e) {
				return new WP_Error('lmfwc_rest_license_expired', $e->getMessage());
			}

			if ($dateNow > $dateExpiresAt) {
				return new WP_Error(
					'lmfwc_rest_license_expired',
					sprintf('The license Key expired at %s.', wp_date( lmfwc_expiration_format(), strtotime( $license->getExpiresAt() ) )),
					array( 'status' => 405 )
				);
			}
		}

		return false;
	}

		/**
		 * Prepares the license data for response by adding extra fields like product and user details.
		 * 
		 * @param LicenseResourceModel $license
		 * @return array
		 */
		private function prepareLicenseData($license) {
			$licenseData = $license->toArray();
			
			// Fetch Product Details
			$product_id = $license->getProductId();
			$licenseData['product_name'] = '-';
			$licenseData['product_image'] = '';
			if ( $product_id ) {
				$product = wc_get_product( $product_id );
				if ( $product ) {
					$licenseData['product_name'] = $product->get_name();
					$image_id = $product->get_image_id();
					if ($image_id) {
						$licenseData['product_image'] = wp_get_attachment_image_url($image_id, 'thumbnail');
					}
				}
			}

			// Fetch User Details
			$user_id = $license->getUserId();
			$licenseData['user_name'] = 'Guest';
			$licenseData['user_login'] = '-';
			$licenseData['user_email'] = '-';
			$licenseData['user_avatar'] = '';
			if ( $user_id ) {
				$user = get_userdata( $user_id );
				if ( $user ) {
					$licenseData['user_name'] = $user->display_name;
					$licenseData['user_login'] = $user->user_login;
					$licenseData['user_email'] = $user->user_email;
					$licenseData['user_first_name'] = $user->first_name;
					$licenseData['user_last_name'] = $user->last_name;
					$licenseData['user_avatar'] = get_avatar_url($user_id);
				}
			}

			// Fetch Creator/Modifier Details
			$created_by_id = $license->getCreatedBy();
			$licenseData['created_by_name'] = 'System';
			if ($created_by_id) {
				$created_by = get_userdata($created_by_id);
				if ($created_by) $licenseData['created_by_name'] = $created_by->display_name;
			}

			$updated_by_id = $license->getUpdatedBy();
			$licenseData['updated_by_name'] = '-';
			if ($updated_by_id) {
				$updated_by = get_userdata($updated_by_id);
				if ($updated_by) $licenseData['updated_by_name'] = $updated_by->display_name;
			}

			// Fetch Order Details
			$order_id = $license->getOrderId();
			$licenseData['order_total'] = 0;
			$licenseData['order_currency'] = get_woocommerce_currency();
			$licenseData['order_status'] = '-';
			if ($order_id) {
				$order = wc_get_order($order_id);
				if ($order) {
					$licenseData['order_total'] = (float)$order->get_total();
					$licenseData['order_currency'] = $order->get_currency();
					$licenseData['order_status'] = $order->get_status();
				}
			}

			// Ensure snake_case keys for frontend compatibility
			$licenseData['id']                  = $license->getId();
			$licenseData['order_id']            = $license->getOrderId();
			$licenseData['product_id']          = $license->getProductId();
			$licenseData['user_id']             = $license->getUserId();
			$licenseData['times_activated']     = $license->getTimesActivated();
			$licenseData['times_activated_max'] = $license->getTimesActivatedMax();
			$licenseData['created_at']          = $license->getCreatedAt();
			$licenseData['updated_at']          = $license->getUpdatedAt();
			$licenseData['expires_at']          = $license->getExpiresAt();
			$licenseData['status']              = $license->getStatus();

			// Remove the hash and decrypt the license key
			unset($licenseData['hash']);
			$licenseData['licenseKey'] = $license->getDecryptedLicenseKey();
			$licenseData['license_key'] = $licenseData['licenseKey'];

			return $licenseData;
		}
}
