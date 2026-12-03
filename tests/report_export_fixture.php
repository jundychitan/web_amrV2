<?php
// Loaded only by disposable localhost fixtures, never by deployed controllers.
class Report_export_fixture extends CI_Model {
    public function meter_location_report_query_procedure_limit($site, $from, $to, $role, $sap, $building) {
        $this->check_failure();
        return $this->db->query(
            'SELECT * FROM fixture_rows WHERE meter_site_name = ? AND (? = ? OR building = ?)',
            array($site, $building, 'All', $building))->result_array();
    }
    private function check_failure() {
        if ($this->db->query('SELECT fail FROM fixture_flags')->row_array()['fail']) {
            throw new RuntimeException('Private fixture storage details');
        }
    }
    private function row($site = 'SITE') {
        $row = array_fill_keys($GLOBALS['fixture_report_columns'], 0);
        $id = $site === 'ROBINSONS' ? 3 : ($site === 'OTHER' ? 2 : 1);
        return array_merge($row, array(
            'id' => $id, 'site_code' => $site, 'site_name' => '<b>Site Name</b>',
            'business_entity' => $site, 'meter_site_id' => $id, 'meter_site_name' => $site,
            'rtu_site_id' => $id, 'rtu_site_name' => $site, 'company_no' => 7, 'site_cut_off' => 1,
            'meter_name' => '000123', 'meter_name_addressable' => 0, 'meter_default_name' => '01',
            'rtu_sn_number_id' => $id === 3 ? 43 : 42, 'rtu_sn_number' => 'GW-'.$site,
            'customer_name' => '<script>bad</script>Client, "Name"', 'physical_location' => 'Floor',
            'rtu_physical_location' => 'Gateway Floor', 'building' => 'B1', 'meter_type' => '3P',
            'meter_config_file' => 'elite.cfg', 'meter_status' => 'Active', 'meter_multiplier' => 2,
            'meter_model' => 'Elite', 'measuring_point' => '=2+2', 'soft_rev' => '1.0',
            'mac_addr' => 'aa:bb:cc:dd:ee:ff', 'phone_no_or_ip_address' => '192.0.2.10',
            'idf_number' => '01', 'idf_port' => '01', 'switch_name' => 'SW',
            'device_ip_range' => '192.0.2.0/24', 'ip_netmask' => '255.255.255.0', 'ip_gateway' => '192.0.2.1',
            'wh_total' => 1000.25, 'min_wh_total' => 1000.25, 'max_wh_total' => 2500.75,
            'current_reading' => 3000, 'prev_reading' => 2000, 'past_two_months_reading' => 1000,
            'vrms_a' => 231, 'vrms_b' => 232, 'vrms_c' => 233, 'vab' => 401, 'vbc' => 402, 'vac' => 403,
            'datetime' => '2026-11-01 00:15:00', 'date_start' => '2026-11-01 00:00:00',
            'date_end' => '2026-11-01 00:15:00', 'min_date' => '2026-11-01 00:00:00',
            'max_date' => '2026-11-01 00:15:00', 'min_datetime' => '2026-11-01 00:00:00',
            'max_datetime' => '2026-11-01 00:15:00', 'last_log_update' => '2026-10-30 00:00:00',
            'current_reading_datetime' => '2026-11-01 00:00:00',
            'prev_reading_datetime' => '2026-10-01 00:00:00',
            'past_two_months_reading_datetime' => '2026-09-01 00:00:00'
        ));
    }
    public function __call($method, $args) {
        $this->check_failure();
        $by_id = function ($id) { return (int) $id === 3 ? 'ROBINSONS' : ((int) $id === 2 ? 'OTHER' : 'SITE'); };
        if (in_array($method, array('site_details', 'query_site_cut_off', 'get_selected_site_by_code'), TRUE)) {
            return $this->row($args[0]);
        }
        if ($method === 'get_selected_site_by_id') { return $this->row($by_id($args[0])); }
        if ($method === 'get_meter_info') { return $this->row($args[1]); }
        if (in_array($method, array('fifteen_minutes_query', 'hourly_query', 'meter_daily_report_query'), TRUE)) {
            return $this->row($args[2]);
        }
        if ($method === 'get_physical_location_meter_list') { return array(array('physical_location' => 'Floor')); }
        if ($method === 'get_location_meter_list') {
            return array(array('meter_id' => '000123', 'customer_name' => '<script>bad</script>Client'));
        }
        if ($method === 'get_building_list') {
            return array(array('building_name' => 'B1', 'building_description' => '<script>bad</script>'));
        }
        if ($method === 'gateway_meter_list') { return array($this->row((int) $args[0] === 43 ? 'ROBINSONS' : 'SITE')); }
        if ($method === 'meter_by_physical_location_list') { return array($this->row($args[1])); }
        if ($method === 'location_gateway_list') {
            $row = $this->row($args[0]);
            $row['id'] = $args[0] === 'ROBINSONS' ? 43 : 42;
            return array($row);
        }
        if (in_array($method, array('offline_meters', 'offline_meters_per_gateway'), TRUE)) {
            return array($this->row($by_id($args[0])));
        }
        if ($method === 'offline_gateway_per_site') { return array($this->row($by_id($args[1]))); }
        if ($method === 'offline_gateway') { return array($this->row('SITE'), $this->row('OTHER')); }
        if (in_array($method, array('meter_all_logs_report', 'meter_sap_list_report_query',
                                  'meter_sap_report_query', 'meter_sap_report_query_robinsons',
                                  'meter_sap_report_query_old_format'), TRUE)) {
            return array($this->row($args[0]));
        }
        throw new RuntimeException('Unexpected synthetic report method');
    }
}
