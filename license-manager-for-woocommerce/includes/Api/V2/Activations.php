<?php
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Table names from $wpdb->prefix (trusted); $where built via $wpdb->prepare(). False positive on interpolated table names.

namespace LicenseManagerForWooCommerce\Api\V2;

use Exception;
use LicenseManagerForWooCommerce\Abstracts\RestController as LMFWC_REST_Controller;
use LicenseManagerForWooCommerce\Repositories\Resources\LicenseActivations as ActivationsResourceRepository;
use LicenseManagerForWooCommerce\Repositories\Resources\License as LicenseResourceRepository;
use LicenseManagerForWooCommerce\Enums\ActivationSource;
use WP_REST_Server;
use WP_REST_Request;
use WP_Error;

defined('ABSPATH') || exit;

class Activations extends LMFWC_REST_Controller {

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
    protected $rest_base = 'activations';

    /**
     * Register routes
     */
    public function register_routes() {
        register_rest_route(
            $this->namespace,
            $this->rest_base,
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array($this, 'getActivations'),
                    'permission_callback' => array($this, 'permissionCallback'),
                ),
            )
        );

        register_rest_route(
            $this->namespace,
            $this->rest_base . '/(?P<id>[\d]+)',
            array(
                array(
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => array($this, 'deleteActivation'),
                    'permission_callback' => array($this, 'permissionCallback'),
                    'args'                => array(
                        'id' => array(
                            'description' => 'Activation ID',
                            'type'        => 'integer',
                        ),
                    ),
                ),
                array(
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => array($this, 'deactivateActivation'),
                    'permission_callback' => array($this, 'permissionCallback'),
                    'args'                => array(
                        'id' => array(
                            'description' => 'Activation ID',
                            'type'        => 'integer',
                        ),
                        'status' => array(
                            'description' => 'Status (active or inactive)',
                            'type'        => 'string',
                            'required'    => false,
                        ),
                    ),
                ),
            )
        );

        register_rest_route(
            $this->namespace,
            $this->rest_base . '/bulk-delete',
            array(
                array(
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => array($this, 'bulkDeleteActivations'),
                    'permission_callback' => array($this, 'permissionCallback'),
                ),
            )
        );
    }

    /**
     * Get all activations
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function getActivations(WP_REST_Request $request) {
        if (!$this->permissionCheck('license', 'read')) {
            return new WP_Error(
                'lmfwc_rest_cannot_view',
                __('Sorry, you cannot view these resources.', 'license-manager-for-woocommerce'),
                array('status' => $this->authorizationRequiredCode())
            );
        }

        $status_filter = $request->get_param('status');
        $search_term   = $request->get_param('search');

        try {
            $repo = ActivationsResourceRepository::instance();
            global $wpdb;
            $table = $repo->getTable();
            
            $where = "1=1";
            if ($status_filter === 'active') {
                $where .= " AND (deactivated_at IS NULL OR deactivated_at = '0000-00-00 00:00:00')";
            } elseif ($status_filter === 'deactivated') {
                $where .= " AND (deactivated_at IS NOT NULL AND deactivated_at != '0000-00-00 00:00:00')";
            }

            if ($search_term) {
                $like = '%' . $wpdb->esc_like($search_term) . '%';
                $where .= $wpdb->prepare(" AND (token LIKE %s OR label LIKE %s OR ip_address LIKE %s)", $like, $like, $like);
            }

            $total_records = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE {$where}");
            // Removed LIMIT and OFFSET to fetch all records at once
            $results = $wpdb->get_results("SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC");
            
            $activations = array();
            if ($results) {
                $modelClass = $repo->getModel();
                foreach ($results as $row) {
                    $activations[] = new $modelClass($row);
                }
            }

            $overall_counts = array(
                'all'         => (int) $repo->count(),
                'active'      => (int) $repo->countBy(array('deactivated_at' => null)),
                'deactivated' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE deactivated_at IS NOT NULL AND deactivated_at != '0000-00-00 00:00:00'")
            );

            if (!$activations) {
                return $this->response(true, array(
                    'activations' => array(),
                    'counts'      => $overall_counts,
                    'pagination'  => array(
                        'total_records' => 0,
                        'total_pages'   => 0,
                        'current_page'  => 1,
                        'per_page'      => 0
                    )
                ), 200);
            }
        } catch (Exception $e) {
            return new WP_Error(
                'lmfwc_rest_data_error',
                $e->getMessage(),
                array('status' => 500)
            );
        }

        // Collect all license IDs to fetch them in one go (optimize N+1)
        $licenseIds = array_unique(array_filter(array_map(function($a) {
            return $a->getLicenseId();
        }, $activations)));

        $licensesMap = array();
        if (!empty($licenseIds)) {
            $licenses = LicenseResourceRepository::instance()->findAllBy(array('id' => $licenseIds));
            foreach ($licenses as $license) {
                $licensesMap[$license->getId()] = $license;
            }
        }

        $response = array();
        foreach ($activations as $activation) {
            $data = $activation->toArray();
            $licenseId = $activation->getLicenseId();
            
            if (isset($licensesMap[$licenseId])) {
                $license = $licensesMap[$licenseId];
                $data['license_id']   = $licenseId;
                $data['license_key']  = $license->getDecryptedLicenseKey();
                $data['product_id']   = $license->getProductId();
                $data['times_activated_max'] = $license->getTimesActivatedMax();
                
                if ($data['product_id']) {
                    $product = wc_get_product($data['product_id']);
                    $data['product_name'] = $product ? $product->get_name() : __('Unknown Product', 'license-manager-for-woocommerce');
                }

                $data['customer_id'] = $license->getUserId();
            } else {
                $data['license_key'] = null;
                $data['product_id']  = null;
                $data['product_name'] = __('License Deleted', 'license-manager-for-woocommerce');
                $data['customer_id'] = null;
                $data['times_activated_max'] = 0;
            }

            // Fetch Creator/Modifier Details
            $data['created_by_name'] = 'System';
            if (method_exists($activation, 'getCreatedBy')) {
                $created_by_id = $activation->getCreatedBy();
                if ($created_by_id) {
                    $created_by = get_userdata($created_by_id);
                    if ($created_by) $data['created_by_name'] = $created_by->display_name;
                }
            }

            $response[] = $data;
        }

        return $this->response(true, array(
            'activations' => $response,
            'counts'      => $overall_counts,
            'pagination'  => array(
                'total_records' => $total_records,
                'total_pages'   => 1,
                'current_page'  => 1,
                'per_page'      => $total_records
            )
        ), 200);
    }

    /**
     * Delete an activation
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function deleteActivation($request) {
        if (!$this->permissionCheck('license', 'delete')) {
            return new WP_Error(
                'lmfwc_rest_cannot_delete',
                __('Sorry, you cannot delete this resource.', 'license-manager-for-woocommerce'),
                array('status' => $this->authorizationRequiredCode())
            );
        }

        $id = $request->get_param('id');

        try {
            $activation = ActivationsResourceRepository::instance()->findBy(array('id' => $id));
            if (!$activation) {
                return new WP_Error('lmfwc_rest_not_found', 'Activation not found', array('status' => 404));
            }
            
            // Decrement license activation count logic is handled here strictly or in repo?
            // The WP Admin list table handled it manually. We should replicate that.
            $license_id = $activation->getLicenseId();
            $license = LicenseResourceRepository::instance()->findBy(array('id' => $license_id));
            
            $result = ActivationsResourceRepository::instance()->delete(array($id));
            
            if ($result && $license) {
                // Update license activation count
                $timesActivated = max(0, $license->getTimesActivated() - 1);
                LicenseResourceRepository::instance()->update($license_id, array(
                    'times_activated' => $timesActivated,
                ));
            }

            return $this->response(true, array('deleted' => true), 200);

        } catch (Exception $e) {
            return new WP_Error(
                'lmfwc_rest_data_error',
                $e->getMessage(),
                array('status' => 500)
            );
        }
    }
    
    /**
     * Deactivate/Activate an activation
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function deactivateActivation($request) {
        if (!$this->permissionCheck('license', 'edit')) {
            return new WP_Error(
                'lmfwc_rest_cannot_edit',
                __('Sorry, you cannot edit this resource.', 'license-manager-for-woocommerce'),
                array('status' => $this->authorizationRequiredCode())
            );
        }

        $id = $request->get_param('id');
        $status = $request->get_param('status');

        try {
            $activation = ActivationsResourceRepository::instance()->findBy(array('id' => $id));
            if (!$activation) {
                return new WP_Error('lmfwc_rest_not_found', 'Activation not found', array('status' => 404));
            }

            if ($status === 'active') {
                $deactivated_at = null;
            } elseif ($status === 'inactive') {
                $deactivated_at = current_time('mysql');
            } else {
                // Toggle if status not provided
                $deactivated_at = $activation->getDeactivatedAt() ? null : current_time('mysql');
            }

            $result = ActivationsResourceRepository::instance()->update($id, array(
                'deactivated_at' => $deactivated_at,
            ));

            return $this->response($result, array('deactivated_at' => $deactivated_at), 200);

        } catch (Exception $e) {
            return new WP_Error(
                'lmfwc_rest_data_error',
                $e->getMessage(),
                array('status' => 500)
            );
        }
    }
    /**
     * Bulk delete activations
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function bulkDeleteActivations($request) {
        if (!$this->permissionCheck('license', 'delete')) {
            return new WP_Error(
                'lmfwc_rest_cannot_delete',
                __('Sorry, you cannot delete these resources.', 'license-manager-for-woocommerce'),
                array('status' => $this->authorizationRequiredCode())
            );
        }

        $ids = $request->get_param('ids');
        if (!is_array($ids) || empty($ids)) {
             return new WP_Error('lmfwc_rest_invalid_params', 'Invalid or empty IDs array', array('status' => 400));
        }

        try {
            $repo = ActivationsResourceRepository::instance();
            $licenseRepo = LicenseResourceRepository::instance();
            
            $successCount = 0;
            $deletedIds = [];

            foreach ($ids as $id) {
                $activation = $repo->findBy(array('id' => $id));
                if ($activation) {
                    $license_id = $activation->getLicenseId();
                    $license = $licenseRepo->findBy(array('id' => $license_id));
                    
                    if ($repo->delete(array($id))) {
                        $successCount++;
                        $deletedIds[] = $id;
                        
                        // Decrement license activation count
                        if ($license) {
                             $timesActivated = max(0, $license->getTimesActivated() - 1);
                             $licenseRepo->update($license_id, array(
                                 'times_activated' => $timesActivated,
                             ));
                        }
                    }
                }
            }

            return $this->response(true, array(
                'deletedIds' => $deletedIds,
                'count' => $successCount
            ), 200);

        } catch (Exception $e) {
            return new WP_Error('lmfwc_rest_error', $e->getMessage(), array('status' => 500));
        }
    }
}
