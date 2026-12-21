<?php
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Dashboard analytics queries use trusted $wpdb->prefix table names and pre-prepared $date_where clauses from $wpdb->prepare(). Table names are not user input.

namespace LicenseManagerForWooCommerce\Api\V2;

use Exception;
use LicenseManagerForWooCommerce\Abstracts\RestController as LMFWC_REST_Controller;
use LicenseManagerForWooCommerce\Repositories\Resources\License as LicenseResourceRepository;
use LicenseManagerForWooCommerce\Repositories\Resources\LicenseActivations as ActivationsResourceRepository;
use LicenseManagerForWooCommerce\Repositories\Resources\Generator as GeneratorResourceRepository;
use WP_REST_Server;
use WP_REST_Request;
use WP_Error;

defined('ABSPATH') || exit;

class Dashboard extends LMFWC_REST_Controller {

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
    protected $rest_base = 'dashboard';

    /**
     * Register routes
     */
    public function register_routes() {
        register_rest_route(
            $this->namespace,
            $this->rest_base . '/stats',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array($this, 'getDashboardStats'),
                    'permission_callback' => array($this, 'permissionCallback'),
                    'args'                => array(
                        'date_range' => array(
                            'description' => 'Date range filter: today, 7d, 30d, custom',
                            'type'        => 'string',
                            'default'     => '30d',
                            'enum'        => array('today', '7d', '30d', 'custom'),
                        ),
                        'start_date' => array(
                            'description' => 'Start date for custom range (ISO 8601)',
                            'type'        => 'string',
                            'required'    => false,
                        ),
                        'end_date' => array(
                            'description' => 'End date for custom range (ISO 8601)',
                            'type'        => 'string',
                            'required'    => false,
                        ),
                        'include_global_distribution' => array(
                            'description' => 'Ignore date range for product distribution chart',
                            'type'        => 'boolean',
                            'default'     => false,
                        ),
                    ),
                ),
            )
        );
    }

    /**
     * Get all dashboard statistics in one request
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    /**
     * Get all dashboard statistics in one request
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function getDashboardStats($request) {
        if (!$this->permissionCheck('license', 'read')) {
            return new WP_Error(
                'lmfwc_rest_cannot_view',
                __('Sorry, you cannot view these resources.', 'license-manager-for-woocommerce'),
                array('status' => $this->authorizationRequiredCode())
            );
        }

        $date_range = $request->get_param('date_range');
        $start_date = $request->get_param('start_date');
        $end_date = $request->get_param('end_date');

        try {
            global $wpdb;
            
            // Calculate date filter
            $date_where = $this->getDateWhereClause($date_range, $start_date, $end_date);
            
            // Fetch all data with optimized queries
            $licenses_data = $this->getLicensesData($date_where);
            $activations_data = $this->getActivationsData($date_where);
            $generators_data = $this->getGeneratorsData($date_where);
            $installations_data = $this->getInstallationsData($date_where);
            $applications_data = $this->getApplicationsData($date_where);
            
            // New: Server-side Chart Data
            $include_global_distribution = rest_sanitize_boolean($request->get_param('include_global_distribution'));
            $charts_data = $this->getChartsData($date_where, $date_range, $start_date, $end_date, $include_global_distribution);

            // New: Summary Stats (Revenue, Orders, etc.)
            $summary_stats = $this->getSummaryStats($date_where, $date_range, $start_date, $end_date);

            $response_data = array(
                'licenses' => $licenses_data,
                'activations' => $activations_data,
                'generators' => $generators_data,
                'installations' => $installations_data,
                'applications' => $applications_data,
                'charts' => $charts_data,
                'summary' => $summary_stats,
                'global' => $this->getGlobalSummaryStats(),
                'meta' => array(
                    'date_range' => $date_range,
                    'generated_at' => current_time('c'),
                ),
            );


            return $this->response(true, $response_data, 200);

        } catch (Exception $e) {
            return new WP_Error(
                'lmfwc_rest_data_error',
                $e->getMessage(),
                array('status' => 500)
            );
        }
    }

    /**
     * Map product_id counts into named pie slices, including licenses with no product.
     *
     * @param array|null $results
     * @return array
     */
    private function mapProductDistribution($results) {
        $distribution = array();
        $unassigned = 0;

        if ($results) {
            foreach ($results as $row) {
                $pid = intval($row['product_id']);
                $count = intval($row['count']);
                if ($pid > 0) {
                    $product = function_exists('wc_get_product') ? wc_get_product($pid) : null;
                    $distribution[] = array(
                        'name'  => $product ? $product->get_name() : sprintf('Product #%d', $pid),
                        'value' => $count,
                    );
                } else {
                    $unassigned += $count;
                }
            }
        }

        if ($unassigned > 0) {
            $distribution[] = array(
                'name'  => __('Unassigned', 'license-manager-for-woocommerce'),
                'value' => $unassigned,
            );
        }

        return $distribution;
    }

    /**
     * Calculate chart data (Trends & Distribution) server-side
     */
    private function getChartsData($date_where, $date_range, $start_date, $end_date, $include_global_distribution = false) {
        global $wpdb;
        $licenses_table = $wpdb->prefix . 'lmfwc_licenses';
        $activations_table = $wpdb->prefix . 'lmfwc_activations';
        
        // Trend queries use direct JOINs for performance

        $dist_date_where = $include_global_distribution ? '' : str_replace('created_at', 'l.created_at', $date_where);
        $dist_query = "SELECT l.product_id, COUNT(*) as count 
                       FROM {$licenses_table} l
                       LEFT JOIN {$wpdb->posts} p ON l.order_id = p.ID
                       WHERE 1=1 {$dist_date_where} 
                       AND (l.order_id = 0 OR (p.post_type = 'shop_order' AND p.post_status IN ('wc-completed', 'wc-processing')))
                       GROUP BY l.product_id 
                       ORDER BY count DESC 
                       LIMIT 5";
        $dist_results = $wpdb->get_results($dist_query, ARRAY_A);
        $product_distribution = $this->mapProductDistribution($dist_results);

        // 1b. Active Product Distribution (Specifically for Active licenses)
        $active_dist_query = "SELECT l.product_id, COUNT(*) as count 
                              FROM {$licenses_table} l
                              LEFT JOIN {$wpdb->posts} p ON l.order_id = p.ID
                              WHERE l.status = 3 {$dist_date_where}
                              AND (l.order_id = 0 OR (p.post_type = 'shop_order' AND p.post_status IN ('wc-completed', 'wc-processing')))
                              GROUP BY l.product_id 
                              ORDER BY count DESC";
        $active_results = $wpdb->get_results($active_dist_query, ARRAY_A);
        $active_distribution = $this->mapProductDistribution($active_results);
        
        $trends_data = array();
        $date_format = '%Y-%m';
        $start_trend = date('Y-m-01 00:00:00', strtotime('-5 months'));
        
        if ($date_range === 'today') {
            $date_format = '%Y-%m-%d %H:00';
            $start_trend = date('Y-m-d 00:00:00');
            for ($i = 0; $i < 24; $i++) {
                $key = date('Y-m-d ') . sprintf('%02d:00', $i);
                $trends_data[$key] = array('name' => date('ga', strtotime($key)), 'value' => 0, 'activations' => 0);
            }
        } elseif ($date_range === '7d' || $date_range === '30d' || $date_range === 'custom') {
            $date_format = '%Y-%m-%d';
            $days = ($date_range === '7d') ? 7 : 30;
            $end_time = current_time('timestamp');
            
            if ($date_range === 'custom' && $start_date && $end_date) {
                $end_time = strtotime($end_date);
                $start_time = strtotime($start_date);
                $days = max(1, round(($end_time - $start_time) / 86400));
            }
            
            $start_trend = date('Y-m-d 00:00:00', strtotime("-".($days-1)." days", $end_time));
            for ($i = $days - 1; $i >= 0; $i--) {
                $time = strtotime("-$i days", $end_time);
                $key = date('Y-m-d', $time);
                $trends_data[$key] = array('name' => date('M j', $time), 'value' => 0, 'activations' => 0);
            }
        } else {
            for ($i = 5; $i >= 0; $i--) {
                $time = strtotime("-$i months");
                $key = date('Y-m', $time);
                $month_names = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                $trends_data[$key] = array('name' => $month_names[intval(date('m', $time)) - 1], 'value' => 0, 'activations' => 0);
            }
        }
        
        $lic_trend_date_where = str_replace('created_at', 'l.created_at', $date_where);
        $lic_trend_query = "SELECT DATE_FORMAT(l.created_at, %s) as period, COUNT(*) as count 
                            FROM {$licenses_table} l
                            LEFT JOIN {$wpdb->posts} p ON l.order_id = p.ID
                            WHERE l.created_at >= %s {$lic_trend_date_where}
                            AND (l.order_id = 0 OR (p.post_type = 'shop_order' AND p.post_status IN ('wc-completed', 'wc-processing')))
                            GROUP BY period";
        $lic_trends = $wpdb->get_results($wpdb->prepare($lic_trend_query, $date_format, $start_trend), ARRAY_A);
        
        $act_trend_date_where = str_replace('created_at', 'a.created_at', $date_where);
        $act_trend_query = "SELECT DATE_FORMAT(a.created_at, %s) as period, COUNT(*) as count 
                            FROM {$activations_table} a
                            JOIN {$licenses_table} l ON a.license_id = l.id
                            LEFT JOIN {$wpdb->posts} p ON l.order_id = p.ID
                            WHERE a.created_at >= %s {$act_trend_date_where} 
                            AND (l.order_id = 0 OR (p.post_type = 'shop_order' AND p.post_status IN ('wc-completed', 'wc-processing')))
                            GROUP BY period";
        $act_trends = $wpdb->get_results($wpdb->prepare($act_trend_query, $date_format, $start_trend), ARRAY_A);
        
        if ($lic_trends) {
            foreach ($lic_trends as $row) {
                if (isset($trends_data[$row['period']])) {
                    $trends_data[$row['period']]['value'] = intval($row['count']);
                }
            }
        }
        if ($act_trends) {
            foreach ($act_trends as $row) {
                if (isset($trends_data[$row['period']])) {
                    $trends_data[$row['period']]['activations'] = intval($row['count']);
                }
            }
        }
        
        return array(
            'distribution' => $product_distribution,
            'active_distribution' => $active_distribution,
            'trends' => array_values($trends_data)
        );
    }
    /**
     * Checks once per request whether an optional (Pro) table exists.
     *
     * @param string $table Full table name incl. prefix.
     * @return bool
     */
    private function tableExists($table) {
        static $cache = array();
        global $wpdb;
        if (!isset($cache[$table])) {
            $cache[$table] = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
        }
        return $cache[$table];
    }

    /**
     * Get global summary stats (Lifetime)
     */
    private function getGlobalSummaryStats() {
        global $wpdb;
        $licenses_table = $wpdb->prefix . 'lmfwc_licenses';
        $orders_table = $wpdb->prefix . 'wc_order_stats';
        $installations_table = $wpdb->prefix . 'lmfwc_products_installed_on';
        
        $stats = array(
            'revenue' => 0,
            'orders' => 0,
            'customers' => 0,
            'installations' => 0
        );

        // Global Revenue (Optimized JOIN)
        $wc_order_stats_table = $wpdb->prefix . 'wc_order_stats';
        $revenue_query = "SELECT SUM(s.total_sales) 
                         FROM {$wc_order_stats_table} s
                         JOIN {$wpdb->posts} p ON p.ID = s.order_id
                         WHERE p.post_type = 'shop_order' 
                         AND p.post_status IN ('wc-completed', 'wc-processing')
                         AND EXISTS (SELECT 1 FROM {$licenses_table} l WHERE l.order_id = s.order_id)";
        $revenue = floatval($wpdb->get_var($revenue_query));
        $stats['revenue'] = round($revenue, 2);
        
        // Global Orders & Customers (Optimized JOIN)
        $stats['orders'] = intval($wpdb->get_var("SELECT COUNT(DISTINCT l.order_id) 
                                               FROM {$licenses_table} l
                                               JOIN {$wpdb->posts} p ON l.order_id = p.ID
                                               WHERE p.post_type = 'shop_order' 
                                               AND p.post_status IN ('wc-completed', 'wc-processing')"));
                                               
        $stats['customers'] = intval($wpdb->get_var("SELECT COUNT(DISTINCT l.user_id) 
                                                  FROM {$licenses_table} l
                                                  LEFT JOIN {$wpdb->posts} p ON l.order_id = p.ID 
                                                  WHERE l.user_id > 0 
                                                  AND (l.order_id = 0 OR (p.post_type = 'shop_order' AND p.post_status IN ('wc-completed', 'wc-processing')))"));

        // Global Installations (Pro table; not created by the free plugin)
        $stats['installations'] = $this->tableExists($installations_table)
            ? intval($wpdb->get_var("SELECT COUNT(*) FROM {$installations_table}"))
            : 0;

        return $stats;
    }

    /**
     * Get summary stats (Revenue, Orders, Customers) for a specific period
     */
    private function getSummaryStats($date_where, $date_range, $start_date, $end_date) {
        global $wpdb;
        $licenses_table = $wpdb->prefix . 'lmfwc_licenses';
        $orders_table = $wpdb->prefix . 'wc_order_stats';
        
        $stats = array(
            'revenue' => 0,
            'orders' => 0,
            'customers' => 0,
            'currency' => get_woocommerce_currency(),
            'revenue_growth' => '0%',
            'orders_growth' => '0%',
            'customers_growth' => '0%'
        );

        // Adjusted date where for stats table
        $stats_date_where = str_replace('created_at', 'date_created', $date_where);

        // Period Revenue (Optimized JOIN)
        $revenue_query = "SELECT SUM(s.total_sales) 
                         FROM {$orders_table} s
                         JOIN {$wpdb->posts} p ON p.ID = s.order_id
                         WHERE p.post_type = 'shop_order' 
                         AND p.post_status IN ('wc-completed', 'wc-processing')
                         AND EXISTS (SELECT 1 FROM {$licenses_table} lx WHERE lx.order_id = s.order_id)
                         {$stats_date_where}";
        $revenue = floatval($wpdb->get_var($revenue_query));
        $stats['revenue'] = round($revenue, 2);

        // Period Orders
        $orders_query = "SELECT COUNT(DISTINCT s.order_id) 
                        FROM {$orders_table} s
                        JOIN {$wpdb->posts} p ON p.ID = s.order_id
                        WHERE p.post_type = 'shop_order' 
                        AND p.post_status IN ('wc-completed', 'wc-processing')
                        AND EXISTS (SELECT 1 FROM {$licenses_table} lx WHERE lx.order_id = s.order_id)
                        {$stats_date_where}";
        $stats['orders'] = intval($wpdb->get_var($orders_query));
        
        // Period Customers
        $customers_query = "SELECT COUNT(DISTINCT l.user_id) 
                           FROM {$licenses_table} l
                           LEFT JOIN {$wpdb->posts} p ON l.order_id = p.ID
                           WHERE l.user_id > 0 {$date_where}
                           AND (l.order_id = 0 OR (p.post_type = 'shop_order' AND p.post_status IN ('wc-completed', 'wc-processing')))";
        $stats['customers'] = intval($wpdb->get_var($customers_query));

        // Fetch Previous Period for Growth Calculations
        $prev_date_where = $this->getPrevDateWhereClause($date_range, $start_date, $end_date);
        
        if ($prev_date_where) {
            $prev_stats_date_where = str_replace('created_at', 'date_created', $prev_date_where);
            
            $prev_revenue_query = "SELECT SUM(s.total_sales) 
                                  FROM {$orders_table} s
                                  JOIN {$wpdb->posts} p ON p.ID = s.order_id
                                  WHERE p.post_type = 'shop_order' 
                                  AND p.post_status IN ('wc-completed', 'wc-processing')
                                  AND EXISTS (SELECT 1 FROM {$licenses_table} lx WHERE lx.order_id = s.order_id)
                                  {$prev_stats_date_where}";
            $prev_revenue = floatval($wpdb->get_var($prev_revenue_query));
            
            $prev_orders_query = "SELECT COUNT(DISTINCT s.order_id) 
                                 FROM {$orders_table} s
                                 JOIN {$wpdb->posts} p ON p.ID = s.order_id
                                 WHERE p.post_type = 'shop_order' 
                                 AND p.post_status IN ('wc-completed', 'wc-processing')
                                 AND EXISTS (SELECT 1 FROM {$licenses_table} lx WHERE lx.order_id = s.order_id)
                                 {$prev_stats_date_where}";
            $prev_orders = intval($wpdb->get_var($prev_orders_query));
            
            $prev_customers = intval($wpdb->get_var("SELECT COUNT(DISTINCT l.user_id) 
                                                   FROM {$licenses_table} l
                                                   LEFT JOIN {$wpdb->posts} p ON l.order_id = p.ID 
                                                   WHERE l.user_id > 0 {$prev_date_where}
                                                   AND (l.order_id = 0 OR (p.post_type = 'shop_order' AND p.post_status IN ('wc-completed', 'wc-processing')))"));
            
            $calcGrowth = function($curr, $old) {
                if ($old == 0) return $curr > 0 ? '+100%' : '0%';
                $p = (($curr - $old) / $old) * 100;
                return ($p > 0 ? '+' : '') . round((float)$p) . '%';
            };
            
            $stats['revenue_growth'] = $calcGrowth($stats['revenue'], $prev_revenue);
            $stats['orders_growth'] = $calcGrowth($stats['orders'], $prev_orders);
            $stats['customers_growth'] = $calcGrowth($stats['customers'], $prev_customers);
        }

        return $stats;
    }

    /**
     * Generate WHERE clause for PREVIOUS date filtering (Growth comparison)
     */
    private function getPrevDateWhereClause($date_range, $start_date = null, $end_date = null) {
        global $wpdb;
        $now = current_time('mysql');
        
        switch ($date_range) {
            case 'today':
                $yesterday = date('Y-m-d', strtotime('-1 day', strtotime($now)));
                return $wpdb->prepare("AND DATE(created_at) = %s", $yesterday);
                
            case '7d':
                $start = date('Y-m-d H:i:s', strtotime('-14 days', strtotime($now)));
                $end = date('Y-m-d H:i:s', strtotime('-7 days', strtotime($now)));
                return $wpdb->prepare("AND created_at >= %s AND created_at < %s", $start, $end);
                
            case '30d':
                $start = date('Y-m-d H:i:s', strtotime('-60 days', strtotime($now)));
                $end = date('Y-m-d H:i:s', strtotime('-30 days', strtotime($now)));
                return $wpdb->prepare("AND created_at >= %s AND created_at < %s", $start, $end);
                
            case 'custom':
                if ($start_date && $end_date) {
                    $start_time = strtotime($start_date);
                    $end_time = strtotime($end_date);
                    $diff = $end_time - $start_time;
                    $prev_start = date('Y-m-d 00:00:00', $start_time - $diff);
                    $prev_end = date('Y-m-d 23:59:59', $end_time - $diff);
                    return $wpdb->prepare("AND created_at BETWEEN %s AND %s", $prev_start, $prev_end);
                }
                return '';
                
            default:
                return '';
        }
    }

    /**
     * Generate WHERE clause for date filtering
     *
     * @param string $date_range
     * @param string $start_date
     * @param string $end_date
     * @return string
     */
    private function getDateWhereClause($date_range, $start_date = null, $end_date = null) {
        global $wpdb;
        
        $now = current_time('mysql');
        
        switch ($date_range) {
            case 'today':
                $today = date('Y-m-d', strtotime($now));
                return $wpdb->prepare("AND DATE(created_at) = %s", $today);
                
            case '7d':
                $seven_days_ago = date('Y-m-d H:i:s', strtotime('-7 days', strtotime($now)));
                return $wpdb->prepare("AND created_at >= %s", $seven_days_ago);
                
            case '30d':
                $thirty_days_ago = date('Y-m-d H:i:s', strtotime('-30 days', strtotime($now)));
                return $wpdb->prepare("AND created_at >= %s", $thirty_days_ago);
                
            case 'custom':
                if ($start_date && $end_date) {
                    $start = date('Y-m-d 00:00:00', strtotime($start_date));
                    $end = date('Y-m-d 23:59:59', strtotime($end_date));
                    return $wpdb->prepare("AND created_at BETWEEN %s AND %s", $start, $end);
                }
                return '';
                
            default:
                return '';
        }
    }

    /**
     * Attach decrypted key, product name, and customer details to a license row.
     *
     * @param array $license
     * @return array
     */
    private function enrichLicenseRow($license) {
        $product_id = isset($license['product_id']) ? intval($license['product_id']) : 0;
        $user_id    = isset($license['user_id']) ? intval($license['user_id']) : 0;
        $order_id   = isset($license['order_id']) ? intval($license['order_id']) : 0;
        $order      = null;

        $license_obj = LicenseResourceRepository::instance()->findBy(array('id' => $license['id']));
        if ($license_obj) {
            $license['license_key'] = $license_obj->getDecryptedLicenseKey();
        }

        $license['product_name'] = '-';
        if ($product_id > 0 && function_exists('wc_get_product')) {
            $product = wc_get_product($product_id);
            $license['product_name'] = $product ? $product->get_name() : sprintf('Product #%d', $product_id);
        } elseif ($order_id > 0 && function_exists('wc_get_order')) {
            $order = wc_get_order($order_id);
            if ($order) {
                foreach ($order->get_items() as $item) {
                    $item_pid = (int) $item->get_product_id();
                    if ($item_pid <= 0) {
                        continue;
                    }
                    $product = wc_get_product($item_pid);
                    if ($product) {
                        $license['product_id'] = $item_pid;
                        $license['product_name'] = $product->get_name();
                        break;
                    }
                }
            }
        }

        $license['user_name'] = 'Guest';
        $license['user_login'] = '-';
        $license['user_email'] = '-';
        $license['user_first_name'] = '';
        $license['user_last_name'] = '';

        if ($user_id > 0) {
            $user = get_userdata($user_id);
            if ($user) {
                $license['user_name'] = $user->display_name;
                $license['user_login'] = $user->user_login;
                $license['user_email'] = $user->user_email;
                $license['user_first_name'] = $user->first_name;
                $license['user_last_name'] = $user->last_name;
            }
        } elseif ($order_id > 0 && function_exists('wc_get_order')) {
            if (!$order) {
                $order = wc_get_order($order_id);
            }
            if ($order) {
                $billing_name = trim($order->get_formatted_billing_full_name());
                if ($billing_name !== '') {
                    $license['user_name'] = $billing_name;
                }
                $billing_email = $order->get_billing_email();
                if ($billing_email) {
                    $license['user_email'] = $billing_email;
                }
            }
        }

        return $license;
    }

    /**
     * Get licenses data with filtering
     *
     * @param string $date_where
     * @return array
     */
    private function getLicensesData($date_where) {
        global $wpdb;

        $table = $wpdb->prefix . 'lmfwc_licenses';

        $lic_join = " LEFT JOIN {$wpdb->posts} p ON l.order_id = p.ID ";
        $lic_where = " AND (l.order_id = 0 OR (p.post_type = 'shop_order' AND p.post_status IN ('wc-completed', 'wc-processing'))) ";

        $lic_date_where = str_replace('created_at', 'l.created_at', $date_where);
        
        // 1. Get Status Counts (Global - For Management Status Bar)
        // Individual queries are more reliable than GROUP BY for small result sets to avoid mapping errors
        $global_counts = array(
            'total'     => intval($wpdb->get_var("SELECT COUNT(*) FROM {$table} l {$lic_join} WHERE 1=1 {$lic_where}")),
            'active'    => intval($wpdb->get_var("SELECT COUNT(*) FROM {$table} l {$lic_join} WHERE (l.status = 3 OR l.status = 'active') {$lic_where}")),
            'sold'      => intval($wpdb->get_var("SELECT COUNT(*) FROM {$table} l {$lic_join} WHERE (l.status = 1 OR l.status = 'sold') {$lic_where}")),
            'delivered' => intval($wpdb->get_var("SELECT COUNT(*) FROM {$table} l {$lic_join} WHERE (l.status = 2 OR l.status = 'delivered') {$lic_where}")),
            'inactive'  => intval($wpdb->get_var("SELECT COUNT(*) FROM {$table} l {$lic_join} WHERE (l.status = 4 OR l.status = 'inactive') {$lic_where}"))
        );
// ... existing code ...
        // 2. Get Status Counts (Period - For Analytics Data Objects)
        $period_counts = array(
            'total'     => intval($wpdb->get_var("SELECT COUNT(*) FROM {$table} l {$lic_join} WHERE 1=1 {$lic_date_where} {$lic_where}")),
            'active'    => intval($wpdb->get_var("SELECT COUNT(*) FROM {$table} l {$lic_join} WHERE (l.status = 3 OR l.status = 'active') {$lic_date_where} {$lic_where}")),
            'sold'      => intval($wpdb->get_var("SELECT COUNT(*) FROM {$table} l {$lic_join} WHERE (l.status = 1 OR l.status = 'sold') {$lic_date_where} {$lic_where}")),
            'delivered' => intval($wpdb->get_var("SELECT COUNT(*) FROM {$table} l {$lic_join} WHERE (l.status = 2 OR l.status = 'delivered') {$lic_date_where} {$lic_where}")),
            'inactive'  => intval($wpdb->get_var("SELECT COUNT(*) FROM {$table} l {$lic_join} WHERE (l.status = 4 OR l.status = 'inactive') {$lic_date_where} {$lic_where}"))
        );

        // 3. Expiring Soon (Global - Next 7 Days)
        $now = current_time('mysql');
        $next_week = date('Y-m-d H:i:s', strtotime('+7 days', strtotime($now)));
        $expiring_soon = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} l {$lic_join} WHERE l.expires_at > %s AND l.expires_at <= %s AND l.status = 3 {$lic_where}",
            $now, $next_week
        ));

        // 2. Get Recent Licenses (Limit 6)
        // Only fetch what we need to display
        $query = "SELECT l.* FROM {$table} l {$lic_join} WHERE 1=1 {$lic_date_where} {$lic_where} ORDER BY l.id DESC LIMIT 6";
        $licenses = $wpdb->get_results($query, ARRAY_A);
        
        if (!$licenses) $licenses = array();

        // Process only the top 6 licenses
        $recent_licenses = array();
        foreach ($licenses as $license) {
            $recent_licenses[] = $this->enrichLicenseRow($license);
        }

        return array(
            'total'        => $global_counts['total'],
            'active'       => $global_counts['active'],
            'sold'         => $global_counts['sold'],
            'delivered'    => $global_counts['delivered'],
            'inactive'     => $global_counts['inactive'],
            'period'       => array(
                'total'  => $period_counts['total'],
                'active' => $period_counts['active']
            ),
            'expiring_soon' => intval($expiring_soon),
            'recent'       => $recent_licenses,
        );
    }

    /**
     * Get activations data with filtering
     *
     * @param string $date_where
     * @return array
     */
    private function getActivationsData($date_where) {
        global $wpdb;

        $table = $wpdb->prefix . 'lmfwc_activations';

        $lic_join = " JOIN {$wpdb->prefix}lmfwc_licenses l ON a.license_id = l.id LEFT JOIN {$wpdb->posts} p ON l.order_id = p.ID ";
        $lic_where = " AND (l.order_id = 0 OR (p.post_type = 'shop_order' AND p.post_status IN ('wc-completed', 'wc-processing'))) ";

        $act_date_where = str_replace('created_at', 'a.created_at', $date_where);

        // 1. Get Total Count
        $count_query = "SELECT COUNT(*) FROM {$table} a {$lic_join} WHERE 1=1 {$act_date_where} {$lic_where}";
        $total_count = $wpdb->get_var($count_query);

        // 2. Get Recent Activations (Limit 20)
        $query = "SELECT a.* FROM {$table} a {$lic_join} WHERE 1=1 {$act_date_where} {$lic_where} ORDER BY a.id DESC LIMIT 20";
        $activations = $wpdb->get_results($query, ARRAY_A);

        if (!$activations) $activations = array();

        // Enhance with license data
        foreach ($activations as &$activation) {
            if (!empty($activation['license_id'])) {
                $license = LicenseResourceRepository::instance()->findBy(array('id' => $activation['license_id']));
                if ($license) {
                    $activation['license_key'] = $license->getDecryptedLicenseKey();
                    $activation['product_id'] = $license->getProductId();

                    if ($activation['product_id']) {
                        $product = wc_get_product($activation['product_id']);
                        $activation['product_name'] = $product ? $product->get_name() : 'Unknown Product';
                    }
                }
            }
        }

        return array(
            'total' => intval($total_count),
            'data' => $activations,
        );
    }

    /**
     * Get generators data
     *
     * @return array
     */
    private function getGeneratorsData($date_where = '') {
        global $wpdb;
        $table = $wpdb->prefix . 'lmfwc_generators';
        
        try {
            $total_count = $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE 1=1 {$date_where}");
            
            // Limit to 20 recent for activity feed to prevent massive load
            $query = "SELECT * FROM {$table} WHERE 1=1 {$date_where} ORDER BY id DESC LIMIT 20";
            $generators = $wpdb->get_results($query, ARRAY_A);
            
            if (!$generators) $generators = array();
            
            return array(
                'total' => intval($total_count),
                'active' => intval($total_count), // Assuming all valid
                'data' => $generators,
            );
        } catch (Exception $e) {
            return array('total' => 0, 'active' => 0, 'data' => array());
        }
    }

    /**
     * Get installations data with filtering
     *
     * @param string $date_where
     * @return array
     */
    private function getInstallationsData($date_where) {
        global $wpdb;

        $table = $wpdb->prefix . 'lmfwc_products_installed_on';
        if (!$this->tableExists($table)) {
            return array('total' => 0, 'data' => array());
        }
        $date_where_adjusted = str_replace('created_at', 'i.last_ping', $date_where);

        // 1. Get Total Count
        $count_query = "SELECT COUNT(*) FROM {$table} i WHERE 1=1 {$date_where_adjusted}";
        $total_count = $wpdb->get_var($count_query);

        // 2. Get Data for Top Domains
        // We need some data to calculate top domains, but fetching ALL is bad.
        // Let's fetch Top 1000 hosts? Or Aggregated in SQL?
        // SQL aggregation on domains is hard due to URL structure.
        // Compromise: Fetch last 1000 to estimate top domains.
        $lic_join = " JOIN {$wpdb->prefix}lmfwc_licenses l ON i.license_id = l.id LEFT JOIN {$wpdb->posts} p ON l.order_id = p.ID ";
        $lic_where = " AND (l.order_id = 0 OR (p.post_type = 'shop_order' AND p.post_status IN ('wc-completed', 'wc-processing'))) ";
        
        $query = "SELECT i.host, i.product_name, i.license_id, i.last_ping FROM {$table} i {$lic_join} WHERE 1=1 {$date_where_adjusted} {$lic_where} ORDER BY i.id DESC LIMIT 500";
        $installations = $wpdb->get_results($query, ARRAY_A);

        if (!$installations) $installations = array();

        return array(
            'total' => intval($total_count),
            'data' => $installations,
        );
    }

    /**
     * Get applications data
     *
     * @return array
     */
    private function getApplicationsData($date_where = '') {
        global $wpdb;
        
        $table = $wpdb->prefix . 'lmfwc_application';
        
        // Handle cases where table might not exist yet
        if ($wpdb->get_var("SHOW TABLES LIKE '$table'") !== $table) {
            return array('total' => 0, 'data' => array());
        }

        $query = "SELECT * FROM {$table} WHERE 1=1 {$date_where} ORDER BY id DESC";
        $applications = $wpdb->get_results($query, ARRAY_A);
        
        return array(
            'total' => is_array($applications) ? count($applications) : 0,
            'data' => is_array($applications) ? $applications : array(),
        );
    }
}
