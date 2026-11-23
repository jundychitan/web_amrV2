<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Report_data {
    const METHODS = array('site_details', 'get_meter_info', 'meter_all_logs_report',
        'fifteen_minutes_query', 'hourly_query', 'meter_daily_report_query',
        'query_site_cut_off', 'meter_sap_report_query_old_format', 'meter_sap_report_query_robinsons',
        'meter_sap_report_query', 'location_gateway_list', 'get_selected_site_by_code',
        'gateway_meter_list', 'meter_sap_list_report_query', 'offline_meters',
        'offline_meters_per_gateway', 'offline_gateway', 'offline_gateway_per_site',
        'get_selected_site_by_id', 'get_physical_location_meter_list', 'meter_by_physical_location_list');
    private $model;
    private $policy;
    private $scope;
    private $request;
    private $count = 0;
    private $bytes = 0;

    public function __construct($model, $policy, array $scope, array $request) {
        $this->model = $model;
        $this->policy = $policy;
        $this->scope = $scope;
        $this->request = $request;
    }

    public function scope() { return $this->scope; }

    public function __call($method, $arguments) {
        if (!in_array($method, self::METHODS, TRUE)) { throw new LogicException('Unsupported report query.'); }
        $scope = $this->scope;
        $code_first = array('site_details', 'meter_all_logs_report', 'query_site_cut_off',
            'meter_sap_report_query_old_format', 'meter_sap_report_query_robinsons',
            'meter_sap_report_query', 'location_gateway_list', 'get_selected_site_by_code',
            'meter_sap_list_report_query', 'get_physical_location_meter_list');
        if (in_array($method, $code_first, TRUE)
            && (!isset($scope['site_code']) || (string) $arguments[0] !== (string) $scope['site_code'])) {
            throw new Report_access_denied('Cross-site query denied.');
        }
        if (in_array($method, array('get_meter_info', 'fifteen_minutes_query', 'hourly_query', 'meter_daily_report_query'), TRUE)) {
            $site_index = $method === 'get_meter_info' ? 1 : 2;
            if ((string) $arguments[0] !== $this->request['parameters']['meter_name']
                || (string) $arguments[$site_index] !== (string) ($scope['site_code'] ?? '')) {
                throw new Report_access_denied('Cross-meter query denied.');
            }
        }
        $id_index = $method === 'offline_gateway_per_site' ? 1 : 0;
        if (in_array($method, array('offline_meters', 'offline_meters_per_gateway',
                                   'offline_gateway_per_site', 'get_selected_site_by_id'), TRUE)
            && (int) $arguments[$id_index] !== (int) ($scope['id'] ?? 0)) {
            throw new Report_access_denied('Cross-site ID query denied.');
        }
        if ($method === 'meter_by_physical_location_list'
            && (string) $arguments[1] !== (string) ($scope['site_code'] ?? '')) {
            throw new Report_access_denied('Cross-site location query denied.');
        }
        if ($method === 'offline_gateway' && empty($scope['all_sites'])) {
            throw new Report_access_denied('Global query denied.');
        }
        if ($method === 'gateway_meter_list'
            && (!isset($scope['id']) || !$this->policy->gateway_in_site((int) $arguments[0], (int) $scope['id']))) {
            throw new Report_access_denied('Gateway query denied.');
        }
        $debug = $this->model->db->db_debug;
        $this->model->db->db_debug = FALSE;
        try { $result = $this->model->$method(...$arguments); }
        finally { $this->model->db->db_debug = $debug; }
        if (in_array($method, array('fifteen_minutes_query', 'hourly_query', 'meter_daily_report_query'), TRUE)) {
            $result = array_merge(array_fill_keys(array('min_wh_total', 'max_wh_total', 'min_datetime',
                'max_datetime', 'min_date', 'max_date'), NULL), is_array($result) ? $result : array());
        }
        if (is_array($result)) {
            $list = array_is_list($result);
            $size = $list ? count($result) : 1;
            $this->count += $size;
            if ($size > 5000 || $this->count > 10000) { throw new LengthException('Narrow report filters.'); }
            if (isset($scope['id'])) {
                foreach ($list ? $result : array($result) as $row) {
                    foreach (array('rtu_site_id', 'meter_site_id') as $key) {
                        if (isset($row[$key]) && (int) $row[$key] !== (int) $scope['id']) {
                            throw new Report_access_denied('Inconsistent site data.');
                        }
                    }
                }
            }
            array_walk_recursive($result, function ($value) {
                if (is_string($value)) {
                    if (preg_match('//u', $value) !== 1) { throw new UnexpectedValueException('Invalid report text.'); }
                    $this->bytes += strlen($value);
                    if ($this->bytes > 10485760) { throw new LengthException('Report text limit exceeded.'); }
                }
            });
        }
        return $result;
    }
}
