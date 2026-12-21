<?php

namespace LicenseManagerForWooCommerce\Api\V2;

use Exception;
use LicenseManagerForWooCommerce\Abstracts\RestController as LMFWC_REST_Controller;
use LicenseManagerForWooCommerce\Enums\LicenseSource;
use LicenseManagerForWooCommerce\Models\Resources\Generator as GeneratorResourceModel;
use LicenseManagerForWooCommerce\Repositories\Resources\Generator as GeneratorResourceRepository;
use LicenseManagerForWooCommerce\Repositories\Resources\License as LicenseResourceRepository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined('ABSPATH') || exit;

class Generators extends LMFWC_REST_Controller {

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
	protected $rest_base = 'generators';

	/**
	 * Settings
	 *
	 * @var array
	 */
	protected $settings = array();

	/**
	 * Generators constructor.
	 */
	public function __construct() {
		$this->settings = (array) get_option('lmfwc_settings_general');
	}

	/**
	 * Register all the needed routes for this resource.
	 */
	public function register_routes() {
		/**
		 * GET generators
		 *
		 * Retrieves all the available generators from the database.
		 */
		register_rest_route(
			$this->namespace, $this->rest_base, array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getGenerators' ),
					'permission_callback' => array( $this, 'permissionCallback' ),
				),
			)
		);

		/**
		 * POST generators/bulk-delete
		 *
		 * Bulk deletes generators
		 */
		register_rest_route(
			$this->namespace, $this->rest_base . '/bulk-delete', array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'bulkDelete' ),
					'permission_callback' => array( $this, 'permissionCallback' ),
				),
			)
		);

		/**
		 * GET generators/{id}
		 *
		 * Retrieves a single generator from the database.
		 */
		register_rest_route(
			$this->namespace, $this->rest_base . '/(?P<generator_id>[\w-]+)', array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getGenerator' ),
					'permission_callback' => array( $this, 'permissionCallback' ),
					'args'                => array(
						'generator_id' => array(
							'description' => 'Generator ID',
							'type'        => 'integer',
						),
					),
				),
			)
		);

		/**
		 * POST generators
		 *
		 * Creates a new generator in the database
		 */
		register_rest_route(
			$this->namespace, $this->rest_base, array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'createGenerator' ),
					'permission_callback' => array( $this, 'permissionCallback' ),
				),
			)
		);

		/**
		 * PUT generators/{id}
		 *
		 * Updates an already existing generator in the database
		 */
		register_rest_route(
			$this->namespace, $this->rest_base . '/(?P<generator_id>[\w-]+)', array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'updateGenerator' ),
					'permission_callback' => array( $this, 'permissionCallback' ),
					'args'                => array(
						'generator_id' => array(
							'description' => 'Generator ID',
							'type'        => 'integer',
						),
					),
				),
			)
		);

		/**
		 * DELETE generators/{id}
		 *
		 * Updates an already existing generator in the database
		 */
		register_rest_route(
			$this->namespace, $this->rest_base . '/(?P<generator_id>[\w-]+)', array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'deleteGenerator' ),
					'permission_callback' => array( $this, 'permissionCallback' ),
					'args'                => array(
						'generator_id' => array(
							'description' => 'Generator ID',
							'type'        => 'integer',
						),
					),
				),
			)
		);

		/**
		 * POST generators/{id}/generate
		 *
		 * Generates new license keys from a generator (admin UI and REST API).
		 */
		register_rest_route(
			$this->namespace,
			$this->rest_base . '/(?P<generator_id>[\w-]+)/generate',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'generateLicenseKeys' ),
					'permission_callback' => array( $this, 'permissionCallback' ),
					'args'                => array(
						'generator_id' => array(
							'description' => 'Generator ID',
							'type'        => 'integer',
						),
					),
				),
			)
		);

		/**
		 * POST generators/bulk-delete
		 *
		 * Bulk deletes generators
		 */
		register_rest_route(
			$this->namespace, $this->rest_base . '/bulk-delete', array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'bulkDelete' ),
					'permission_callback' => array( $this, 'permissionCallback' ),
				),
			)
		);
	}

	/**
	 * Callback for the GET generators route. Retrieves all generators from the database.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function getGenerators() {
		if (!$this->isRouteEnabled($this->settings, '018')) {
			return $this->routeDisabledError();
		}

		if (!$this->permissionCheck('generator', 'read')) {
			return new WP_Error(
				'lmfwc_rest_cannot_view',
				__('Sorry, you cannot list resources.', 'license-manager-for-woocommerce'),
				array(
					'status' => $this->authorizationRequiredCode(),
				)
			);
		}


		try {
			
			/**
			 *  GeneratorResourceRepository find generator
			 * 
			 * @var GeneratorResourceRepository $generator 
			**/
			$generators = GeneratorResourceRepository::instance()->findAll();
		} catch (Exception $e) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				$e->getMessage(),
				array( 'status' => 404 )
			);
		}

		if (!$generators) {
			return $this->response(true, array(), 200, 'v2/generators');
		}

		$response = array();
		$generator_ids = array_map(function($g) { return $g->getId(); }, $generators);

		// Optimization: Batch fetch product counts for all generators in one query
		global $wpdb;
		$counts_query = $wpdb->prepare(
			"SELECT meta_value as generator_id, COUNT(post_id) as product_count 
			 FROM {$wpdb->postmeta} 
			 WHERE meta_key = 'lmfwc_licensed_product_assigned_generator' 
			 AND meta_value IN (" . implode(',', array_fill(0, count($generator_ids), '%s')) . ")
			 GROUP BY meta_value",
			$generator_ids
		);
		$counts_results = $wpdb->get_results($counts_query, OBJECT_K); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $counts_query is built via $wpdb->prepare() above

		foreach ($generators as $generator) {
			$generatorArray = $generator->toArray();
			$generator_id = (string)$generator->getId();
			$generatorArray['products_count'] = isset($counts_results[$generator_id]) ? (int)$counts_results[$generator_id]->product_count : 0;

            // Fetch Creator/Modifier Details
            $created_by_id = $generator->getCreatedBy();
            $generatorArray['created_by_name'] = 'System';
            if ($created_by_id) {
                $created_by = get_userdata($created_by_id);
                if ($created_by) $generatorArray['created_by_name'] = $created_by->display_name;
            }

            $updated_by_id = $generator->getUpdatedBy();
            $generatorArray['updated_by_name'] = '-';
            if ($updated_by_id) {
                $updated_by = get_userdata($updated_by_id);
                if ($updated_by) $generatorArray['updated_by_name'] = $updated_by->display_name;
            }

			$response[] = $generatorArray;
		}
		do_action( 'lmfwc_web_hook_triger', 'lmfwc_list_generators', $response );
		return $this->response(true, $response, 200, 'v2/generators');
	}

	/**
	 * Callback for the GET generators/{id} route. Retrieves a single generator from the database.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function getGenerator( WP_REST_Request $request ) {
		if (!$this->isRouteEnabled($this->settings, '019')) {
			return $this->routeDisabledError();
		}

		if (!$this->permissionCheck('generator', 'read')) {
			return new WP_Error(
				'lmfwc_rest_cannot_view',
				__('Sorry, you cannot view this resource.', 'license-manager-for-woocommerce'),
				array(
					'status' => $this->authorizationRequiredCode(),
				)
			);
		}

		$generatorId = absint($request->get_param('generator_id'));

		if (!$generatorId) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				'Generator ID is invalid.',
				array( 'status' => 404 )
			);
		}

		try {
			/**
			 *  GeneratorResourceRepository find generator
			 * 
			 * @var GeneratorResourceRepository $generator 
			**/
			$generator = GeneratorResourceRepository::instance()->find($generatorId);
		} catch (Exception $e) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				$e->getMessage(),
				array( 'status' => 404 )
			);
		}

		if (!$generator) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				sprintf(
					'Generator with ID: %d could not be found.',
					$generatorId
				),
				array( 'status' => 404 )
			);
		}

		$generatorArray = $generator->toArray();
		
		// Get products assigned to this generator
		$product_args = array(
			'post_type'  => array('product', 'product_variation'),
			'meta_query' => array(
				array(
					'key'     => 'lmfwc_licensed_product_assigned_generator',
					'value'   => $generator->getId(),
					'compare' => '='
				)
			),
			'posts_per_page' => -1
		);
		$products = new \WP_Query($product_args);
		$assigned_products = array();
		
		if ($products->have_posts()) {
			foreach ($products->posts as $p) {
				$wc_product = wc_get_product($p->ID);
				if ($wc_product) {
					$assigned_products[] = array(
						'id'   => $p->ID,
						'name' => $wc_product->get_name(),
						'edit_url' => get_edit_post_link($p->ID, '')
					);
				}
			}
		}
		$generatorArray['assigned_products'] = $assigned_products;

		return $this->response(true, $generatorArray, 200, 'v2/generators/{id}');
	}

	/**
	 * Callback for the POST generators route. Creates a new generator in the database.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function createGenerator( WP_REST_Request $request ) {
		if (!$this->isRouteEnabled($this->settings, '020')) {
			return $this->routeDisabledError();
		}

		if (!$this->permissionCheck('generator', 'create')) {
			return new WP_Error(
				'lmfwc_rest_cannot_create',
				__('Sorry, you are not allowed to create resources.', 'license-manager-for-woocommerce'),
				array(
					'status' => $this->authorizationRequiredCode(),
				)
			);
		}

		$body = $request->get_params();

		$name              = isset($body['name'])                ? sanitize_text_field($body['name'])      : null;
		$charset           = isset($body['charset'])             ? sanitize_text_field($body['charset'])   : null;
		$chunks            = isset($body['chunks'])              ? absint($body['chunks'])                 : null;
		$chunkLength       = isset($body['chunk_length'])        ? absint($body['chunk_length'])           : null;
		$timesActivatedMax = isset($body['times_activated_max']) ? absint($body['times_activated_max'])    : null;
		$separator         = isset($body['separator'])           ? sanitize_text_field($body['separator']) : null;
		$prefix            = isset($body['prefix'])              ? sanitize_text_field($body['prefix'])    : null;
		$suffix            = isset($body['suffix'])              ? sanitize_text_field($body['suffix'])    : null;
		$expiresIn         = isset($body['expires_in'])          ? absint($body['expires_in'])             : null;
		if (!$expiresIn && isset($body['valid_for'])) {
			$expiresIn = absint($body['valid_for']);
		}

		if (!$name) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				__('The Generator name is missing from the request.', 'license-manager-for-woocommerce'),
				array( 'status' => 404 )
			);
		}

		if (!$charset) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				__('The Generator charset is missing from the request.', 'license-manager-for-woocommerce'),
				array( 'status' => 404 )
			);
		}

		if (!$chunks) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				__('The Generator chunks is missing from the request.', 'license-manager-for-woocommerce'),
				array( 'status' => 404 )
			);
		}

		if (!$chunkLength) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				__('The Generator chunk length is missing from the request.', 'license-manager-for-woocommerce'),
				array( 'status' => 404 )
			);
		}

		try {
			/**
			 *  GeneratorResourceRepository insert generator
			 * 
			 * @var GeneratorResourceRepository $generator 
			**/
			$generator = GeneratorResourceRepository::instance()->insert(
				array(
					'name'                => $name,
					'charset'             => $charset,
					'chunks'              => $chunks,
					'chunk_length'        => $chunkLength,
					'times_activated_max' => $timesActivatedMax,
					'separator'           => $separator,
					'prefix'              => $prefix,
					'suffix'              => $suffix,
					'expires_in'          => $expiresIn,
				)
			);
		} catch (Exception $e) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				$e->getMessage(),
				array( 'status' => 404 )
			);
		}

		if (!$generator) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				__('The Generator could not be added to the database.', 'license-manager-for-woocommerce'),
				array( 'status' => 404 )
			);
		}

		return $this->response(true, $generator->toArray(), 200, 'v2/generators');
	}

	/**
	 * Callback for the PUT generators/{id} route. Updates an existing generator in the database.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function updateGenerator( WP_REST_Request $request ) {
		if (!$this->isRouteEnabled($this->settings, '021')) {
			return $this->routeDisabledError();
		}

		if (!$this->permissionCheck('generator', 'edit')) {
			return new WP_Error(
				'lmfwc_rest_cannot_edit',
				__('Sorry, you are not allowed to edit resources.', 'license-manager-for-woocommerce'),
				array(
					'status' => $this->authorizationRequiredCode(),
				)
			);
		}

		$body        = null;
		$generatorId = null;

		// Set and sanitize the basic parameters to be used.
		if ($request->get_param('generator_id')) {
			$generatorId = absint($request->get_param('generator_id'));
		}

		if ($this->isJson($request->get_body())) {
			$body = json_decode($request->get_body());
		}

		// Validate basic parameters
		if (!$generatorId) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				__('The Generator ID is missing from the request.', 'license-manager-for-woocommerce'),
				array( 'status' => 404 )
			);
		}

		if (!$body) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				'No parameters were provided.',
				array( 'status' => 404 )
			);
		}

		$allowedFields = array(
			'name',
			'charset',
			'chunks',
			'chunk_length',
			'times_activated_max',
			'separator',
			'prefix',
			'suffix',
			'expires_in',
			'valid_for'
		);

		$updateData = array();
		foreach ($allowedFields as $field) {
			if (isset($body->$field)) {
				$updateData[$field] = $body->$field;
			}
		}

		if (isset($updateData['valid_for'])) {
			$updateData['expires_in'] = $updateData['valid_for'];
			unset($updateData['valid_for']);
		}

		if (array_key_exists('name', $updateData) && empty($updateData['name'])) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				'Generator name is invalid.',
				array('status' => 400)
			);
		}

		if (array_key_exists('charset', $updateData) && empty($updateData['charset'])) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				'Generator charset is invalid.',
				array('status' => 400)
			);
		}

		$intFields = array('chunks', 'chunk_length', 'times_activated_max', 'expires_in');
		foreach ($intFields as $field) {
			if (array_key_exists($field, $updateData)) {
				if ($updateData[$field] === '' || $updateData[$field] === null) {
					$updateData[$field] = 0;
				} elseif (!is_numeric($updateData[$field])) {
					return new WP_Error(
						'lmfwc_rest_data_error',
						sprintf('Generator %s must be an absolute integer.', $field),
						array('status' => 400)
					);
				} else {
					$updateData[$field] = absint($updateData[$field]);
				}
			}
		}


		/**
		 *  GeneratorResourceRepository update Generator
		 * 
		 * @var GeneratorResourceRepository $updatedGenerator 
		**/
		$updatedGenerator = GeneratorResourceRepository::instance()->update($generatorId, $updateData);

		if (!$updatedGenerator) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				'The generator could not be updated.',
				array( 'status' => 404 )
			);
		}

		// Handle assigned products
		if (isset($body->assigned_products) && is_array($body->assigned_products)) {
			// Get current assigned products
			$current_products_args = array(
				'post_type'  => array('product', 'product_variation'),
				'meta_query' => array(
					array(
						'key'     => 'lmfwc_licensed_product_assigned_generator',
						'value'   => $generatorId,
						'compare' => '='
					)
				),
				'fields' => 'ids',
				'posts_per_page' => -1
			);
			$current_products_query = new \WP_Query($current_products_args);
			$current_product_ids = $current_products_query->posts;

			$new_product_ids = array_map('absint', $body->assigned_products);

			// Products to add
			$to_add = array_diff($new_product_ids, $current_product_ids);
			foreach ($to_add as $p_id) {
				update_post_meta($p_id, 'lmfwc_licensed_product_assigned_generator', $generatorId);
			}

			// Products to remove
			$to_remove = array_diff($current_product_ids, $new_product_ids);
			foreach ($to_remove as $p_id) {
				delete_post_meta($p_id, 'lmfwc_licensed_product_assigned_generator');
			}
		}

		return $this->response(true, $updatedGenerator->toArray(), 200, 'v2/generators/{id}');
	}

	/**
	 * Callback for the DELETE generators/{id} route. Deletes an existing generator in the database.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function deleteGenerator( WP_REST_Request $request ) {

		if (!$this->isRouteEnabled($this->settings, '022')) {
			return $this->routeDisabledError();
		}

	 

	  $urlParams = $request->get_url_params();
		$generator_id = isset( $urlParams['generator_id'] ) ? sanitize_text_field( $urlParams['generator_id'] ) : '';

		$generator = GeneratorResourceRepository::instance()->delete($generator_id);

		if (!$generator) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				'The generator key could not be found or deleted.',
				array( 'status' => 404 )
			  );
		}
		return $this->response( true, array(), 200, 'v2/generators/{id}' ); 
	}

	/**
	 * Callback for the POST generators/bulk-delete route.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function bulkDelete(WP_REST_Request $request) {
		if (!$this->permissionCheck('generator', 'delete')) {
			return new WP_Error(
				'lmfwc_rest_cannot_delete',
				__('Sorry, you are not allowed to delete resources.', 'license-manager-for-woocommerce'),
				array('status' => $this->authorizationRequiredCode())
			);
		}

		$params = $request->get_json_params();
		$ids = isset($params['ids']) ? $params['ids'] : array();

		if (empty($ids) || !is_array($ids)) {
			return new WP_Error('data_error', 'Invalid or missing IDs.', array('status' => 400));
		}

		$success_count = 0;
		foreach ($ids as $id) {
			$result = GeneratorResourceRepository::instance()->delete(absint($id));
			if ($result) {
				$success_count++;
			}
		}

		return $this->response(true, array(
			'message' => sprintf(__('%d generators deleted successfully.', 'license-manager-for-woocommerce'), $success_count),
			'success_count' => $success_count
		), 200, 'v2/generators/bulk-delete');
	}

	public function generateLicenseKeys( WP_REST_Request $request ) {

		if ( ! $this->isRouteEnabled( $this->settings, '023' ) ) {
			return $this->routeDisabledError( '023' );
		}

		if ( ! $this->permissionCheck( 'generator', 'create' ) ) {
			return new WP_Error(
				'lmfwc_rest_cannot_create',
				__( 'Sorry, you are not allowed to create resources.', 'license-manager-for-woocommerce' ),
				array( 'status' => $this->authorizationRequiredCode() )
			);
		}

		$body         = null;
		$generator_id = null;

		// Set and sanitize the basic parameters to be used.
		if ( $request->get_param( 'generator_id' ) ) {
			$generator_id = absint( $request->get_param( 'generator_id' ) );
		}

		if ( $this->isJson( $request->get_body() ) ) {
			$body = json_decode( $request->get_body(), true );
		}

		// Validate basic parameters
		if ( ! $generator_id ) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				__( 'The Generator ID is missing from the request.', 'license-manager-for-woocommerce' ),
				array( 'status' => 404 )
			);
		}

		if ( ! $body ) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				'No parameters were provided.',
				array( 'status' => 404 )
			);
		}

		$save = isset( $body['save'] ) ? (bool) $body['save'] : true;

		if ( $save ) {
			$status_enum = sanitize_text_field( $body['status'] );
			$status      = $this->getLicenseStatus( $status_enum );
			$order_id    = null;
			$product_id  = null;
			$user_id     = null;

			if ( isset( $body['order_id'] ) ) {
				$order_id = (int) $body['order_id'];

				if ( ! wc_get_order( $order_id ) ) {
					return new WP_Error(
						'lmfwc_rest_data_error',
						'The order does not exist.',
						array( 'status' => 404 )
					);
				}
			}

			if ( isset( $body['product_id'] ) ) {
				$product_id = (int) $body['product_id'];

				if ( ! wc_get_product( $product_id ) ) {
					return new WP_Error(
						'lmfwc_rest_data_error',
						'The product does not exist.',
						array( 'status' => 404 )
					);
				}
			}

			if ( isset( $body['user_id'] ) ) {
				$user_id = (int) $body['user_id'];

				if ( ! get_user_by( 'ID', $user_id ) ) {
					return new WP_Error(
						'lmfwc_rest_data_error',
						'The user does not exist.',
						array( 'status' => 404 )
					);
				}
			}
		}

		$generator = GeneratorResourceRepository::instance()->find( $generator_id );

		if ( ! $generator ) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				sprintf(
					'Generator with ID: %d could not be found.',
					$generator_id
				),
				array( 'status' => 404 )
			);
		}

		$amount = null;

		if ( isset( $body['amount'] ) ) {
			$amount = (int) $body['amount'];
		}

		if ( ! $amount || ! is_int( $amount ) ) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				'Invalid amount',
				array( 'status' => 400 )
			);
		}

		/**
		 * Filter 
		 * 
		 * @since 1.0.0
		 **/
		$licenses = apply_filters( 'lmfwc_generate_license_keys', $amount, $generator );
		
		if ( ! $licenses ) {
			return new WP_Error(
				'lmfwc_rest_data_error',
				'The licenses could not be generated.',
				array( 'status' => 400 )
			);
		}

		if ( $save ) {
			foreach ( $licenses as $license_key ) {
				$data = array(
					/**
				 * Filter 
				 * 
				 * @since 1.0.0
				 **/
					'license_key'         => apply_filters( 'lmfwc_encrypt', $license_key ),
					/**
					 * Filter 
					 * 
					 * @since 1.0.0
					 **/
					'hash'                => apply_filters( 'lmfwc_hash', $license_key ),
					'valid_for'           => $generator->getExpiresIn(),
					'expires_at'          => null,
					'source'              => LicenseSource::API,
					'status'              => $status,
					'times_activated_max' => $generator->getTimesActivatedMax(),
				);

				if (  null !== $order_id ) {
					$data['order_id'] = $order_id;
				}

				if ( null !== $product_id ) {
					$data['product_id'] = $product_id;
				}

				if ( null !== $user_id ) {
					$data['user_id'] = $user_id;
				}
				$data = apply_filters( 'generate_license_key_data', $data, $generator_id); 
				$inserted = LicenseResourceRepository::instance()->insert( $data );
				if ( ! $inserted && function_exists( 'wc_get_logger' ) ) {
					$logger = wc_get_logger();
					$logger->error( sprintf( 'Failed to insert generated license key: %s', $data['license_key'] ), array( 'source' => 'lmfwc-api-error' ) );
				}
			}
		}

		return $this->response( true, $licenses, 'v2/generators/{id}/generate' );
	}
}
