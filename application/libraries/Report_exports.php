<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once APPPATH.'libraries/Report_requests.php';
require_once APPPATH.'libraries/Report_artifact.php';

class Report_access_denied extends RuntimeException {}
class Report_unavailable extends RuntimeException {}

class Report_exports {
    // kind => preview builder, download builder, request method, attachment name
    const KINDS = array(
        'raw' => array('meter_logs_post', 'meter_logs_post', 'POST', 'Meter-readings.xlsx'),
        'fifteen' => array('meter_fifteen_report_post', 'meter_fifteen_report_post', 'POST', 'Meter-15-minute.xlsx'),
        'hourly_demand' => array('meter_hourly_demand_report_post', 'meter_hourly_demand_report_post', 'POST', 'Meter-hourly-demand.xlsx'),
        'hourly' => array('meter_hourly_consumption_report_post', 'meter_hourly_consumption_report_post', 'POST', 'Meter-hourly-consumption.xlsx'),
        'daily' => array('meter_daily_report_post', 'meter_daily_report_post', 'POST', 'Meter-daily.xlsx'),
        'sap_legacy' => array('meter_location_sap_report_post', 'meter_location_sap_report_post', 'GET', 'SAP-legacy.txt'),
        'sap' => array('meter_location_sap_report_post_new', 'meter_location_sap_report_post_new', 'GET', 'SAP-report.csv'),
        'master' => array('meter_location_sap_list_report_post', 'meter_location_sap_list_report_post', 'GET', 'Meter-master.xlsx'),
        'abp' => array('meter_abp_report_post', 'meter_abp_report_download', 'GET', 'as_built_meter_list.xlsx'),
        'meters' => array('meter_list_per_location_report_post', 'meter_list_per_location_report_download', 'GET', 'Meter-list.xlsx'),
        'offline_meters' => array('view_offline_meters', 'download_offline_meters', 'POST', 'Offline-meters.xlsx'),
        'offline_gateways' => array('view_offline_gateway', 'download_offline_gateway', 'POST', 'Offline-gateways.xlsx')
    );
    const METER_KINDS = array('raw', 'fifteen', 'hourly_demand', 'hourly', 'daily');
    private $ci;
    private $root;
    private $artifact = NULL;

    public function __construct($parameters = array()) {
        $this->ci =& get_instance();
        $this->root = $parameters['temporary_root'] ?? sys_get_temp_dir();
        $this->ci->load->library('location_report');
        $this->ci->load->model('report_download_model');
    }

    private function text($value) {
        if (!is_string($value) || strlen($value) > 255 || preg_match('//u', $value) !== 1
            || preg_match('/[\x00-\x1F\x7F]/', $value)) {
            throw new InvalidArgumentException('Invalid report filter.');
        }
        return trim($value);
    }
    private function identifier($value, $zero = FALSE) {
        if ((!is_string($value) && !is_int($value))
            || !preg_match($zero ? '/\A(?:0|[1-9][0-9]{0,9})\z/' : '/\A[1-9][0-9]{0,9}\z/', (string) $value)
            || (float) $value > 2147483647) {
            throw new InvalidArgumentException('Invalid report identifier.');
        }
        return (string) $value;
    }
    private function date($value) {
        $value = $this->text($value);
        $format = strlen($value) === 10 ? 'Y-m-d' : 'Y-m-d H:i:s';
        $date = DateTimeImmutable::createFromFormat('!'.$format, $value);
        if (!$date || $date->format($format) !== $value || (int) $date->format('Y') < 1) {
            throw new InvalidArgumentException('Invalid report date.');
        }
        return $date;
    }

    public function parse($kind, array $input) {
        if (!is_string($kind) || !isset(self::KINDS[$kind])) { throw new InvalidArgumentException('Unknown report.'); }
        $result = array();
        if (in_array($kind, self::METER_KINDS, TRUE)) {
            $allowed = array('location_id', 'meter_name', 'date_log');
            $result['location_id'] = $this->text($input['location_id'] ?? '');
            $result['meter_name'] = $this->text($input['meter_name'] ?? '');
            $range = $this->text($input['date_log'] ?? '');
            $dates = explode(' - ', $range);
            if (count($dates) !== 2 || $result['location_id'] === '' || $result['meter_name'] === '') {
                throw new InvalidArgumentException('Choose a site, meter and dates.');
            }
            $from = $this->date($dates[0]);
            $to = $this->date($dates[1]);
            $seconds = $to->getTimestamp() - $from->getTimestamp();
            if ($seconds === 0 && in_array($kind, array('fifteen', 'hourly_demand', 'hourly'), TRUE)) {
                throw new InvalidArgumentException('Choose an end time after the start time.');
            }
            $step = $kind === 'fifteen' ? 900 : ($kind === 'daily' ? 86400 : 3600);
            if ($seconds < 0 || $seconds > 366 * 86400
                || ($kind !== 'raw' && (int) ceil($seconds / $step) > 5000)) {
                throw new LengthException('Narrow the date range.');
            }
            $result['date_log'] = $range;
        } elseif (in_array($kind, array('sap', 'sap_legacy'), TRUE)) {
            $allowed = array('meter_name', 'meter_role', 'date_start', 'building_list');
            $result['meter_name'] = $this->text($input['meter_name'] ?? '');
            $result['meter_role'] = $this->text($input['meter_role'] ?? 'Client Meter');
            $date = $this->text($input['date_start'] ?? '');
            if (strlen($date) !== 10) { throw new InvalidArgumentException('Choose a cutoff date.'); }
            $this->date($date);
            $result['date_start'] = $date;
            $result['building_list'] = $this->text($input['building_list'] ?? 'All') ?: 'All';
            if ($result['meter_name'] === '' || !in_array(
                $result['meter_role'], array('Client Meter', 'CUSA', 'Check Meter', 'Spare Meter'), TRUE)) {
                throw new InvalidArgumentException('Choose a site and meter role.');
            }
        } elseif (in_array($kind, array('master', 'abp', 'meters'), TRUE)) {
            $allowed = array('business_entity');
            $result['business_entity'] = $this->text($input['business_entity'] ?? '');
            if ($result['business_entity'] === '') { throw new InvalidArgumentException('Choose a site.'); }
        } else {
            $allowed = $kind === 'offline_meters' ? array('site_id', 'rtu_id') : array('site_id');
            $result['site_id'] = $this->identifier($input['site_id'] ?? '', $kind === 'offline_gateways');
            if ($kind === 'offline_meters') { $result['rtu_id'] = $this->identifier($input['rtu_id'] ?? '0', TRUE); }
        }
        if (array_diff(array_keys($input), $allowed)) { throw new InvalidArgumentException('Unexpected report filter.'); }
        return array('kind' => $kind, 'parameters' => $result);
    }

    private function normalize($request) {
        if (!is_array($request) || array_keys($request) !== array('kind', 'parameters')
            || !is_array($request['parameters'])) { throw new InvalidArgumentException('Invalid report request.'); }
        $normalized = $this->parse($request['kind'], $request['parameters']);
        if ($normalized !== $request) { throw new InvalidArgumentException('Invalid report request.'); }
        return $normalized;
    }
    public function resolve($token, array $identity) {
        $registry = new Report_requests();
        $request = $registry->resolve($this->ci->session, $token, $identity);
        try { return $this->normalize($request); } catch (InvalidArgumentException | LengthException $error) { return NULL; }
    }

    public function authorize(array $request, array $identity) {
        $kind = $request['kind'];
        $parameters = $request['parameters'];
        $policy = $this->ci->report_download_model;
        if (in_array($kind, self::METER_KINDS, TRUE)) {
            $site = $policy->authorized_meter($identity['id'], $identity['role'],
                                            $parameters['location_id'], $parameters['meter_name']);
        } elseif (in_array($kind, array('offline_meters', 'offline_gateways'), TRUE)) {
            if ($parameters['site_id'] === '0') {
                if (!$policy->authorized_all_sites($identity['id'], $identity['role'])) {
                    throw new Report_access_denied('Global report access required.');
                }
                return array('all_sites' => TRUE);
            }
            $site = $policy->authorized_site_id($identity['id'], $identity['role'], (int) $parameters['site_id']);
        } else {
            $code = $parameters['business_entity'] ?? $parameters['meter_name'];
            $site = $policy->authorized_site($identity['id'], $identity['role'], $code);
        }
        if ($site === NULL) { throw new Report_access_denied('Report access denied.'); }
        if ($kind === 'offline_meters' && $parameters['rtu_id'] !== '0'
            && !$policy->gateway_in_site((int) $parameters['rtu_id'], (int) $site['id'])) {
            throw new Report_access_denied('Gateway access denied.');
        }
        return $site;
    }

    public function allow_site_selection($value) {
        $output = $this->ci->output;
        $output->set_header('Cache-Control: private, no-store, max-age=0');
        if ($this->ci->input->method(TRUE) !== 'POST') {
            $output->set_header('Allow: POST')->set_status_header(405)->set_output('POST required.');
            return FALSE;
        }
        $identity = $this->ci->location_report->identity($this->ci->session);
        if ($identity === NULL) { $output->set_status_header(401)->set_output('Login required.'); return FALSE; }
        try {
            $code = $this->text($value);
            if ($code === '') { throw new InvalidArgumentException('Choose a site.'); }
            if ($this->ci->report_download_model->authorized_site($identity['id'], $identity['role'], $code) === NULL) {
                $output->set_status_header(403)->set_output('Site access denied.');
                return FALSE;
            }
            return TRUE;
        } catch (InvalidArgumentException $error) {
            $output->set_status_header(400)->set_output('Choose a valid site.');
        } catch (Throwable $error) {
            $output->set_status_header(503)->set_output('Unable to read site information.');
        }
        return FALSE;
    }

    public function respond($kind, $direct = FALSE) {
        $output = $this->ci->output;
        $output->parse_exec_vars = FALSE;
        $output->enable_profiler(FALSE);
        $output->set_header('Cache-Control: private, no-store, max-age=0')
            ->set_header('Referrer-Policy: no-referrer')->set_header('X-Content-Type-Options: nosniff')
            ->set_content_type('text/html', 'utf-8');
        $expected = $direct ? 'GET' : self::KINDS[$kind][2];
        if ($this->ci->input->method(TRUE) !== $expected) {
            $output->set_header('Allow: '.$expected)->set_status_header(405)->set_output('Method not allowed.');
            return;
        }
        $identity = $this->ci->location_report->identity($this->ci->session);
        if ($identity === NULL) { $output->set_status_header(401)->set_output('Login required.'); return; }
        try {
            $input = $expected === 'POST' ? $this->ci->input->post(NULL, FALSE) : $this->ci->input->get(NULL, FALSE);
            $input = is_array($input) ? $input : array();
            if ($direct && $kind === 'abp' && isset($input['meter_name'])) {
                if (isset($input['business_entity'])) { throw new InvalidArgumentException('Duplicate site filter.'); }
                $input['business_entity'] = $input['meter_name'];
                unset($input['meter_name']);
            }
            $request = $this->parse($kind, $input);
            $scope = $this->authorize($request, $identity);
            $token = (new Report_requests())->register($this->ci->session, $request, $identity);
            $url = site_url('report_download/index/'.$token);
            if ($direct) { $output->set_header('Location: '.$url)->set_status_header(303)->set_output(''); return; }
            $html = $this->render($request, $scope, $url, FALSE);
            $output->set_output($html);
        } catch (Report_access_denied $error) {
            $output->set_status_header(403)->set_output('Report access denied.');
        } catch (InvalidArgumentException $error) {
            $output->set_status_header(400)->set_output('Choose valid report filters.');
        } catch (LengthException $error) {
            $output->set_status_header(422)->set_output('Report is too large. Narrow the filters.');
        } catch (Throwable $error) {
            log_message('error', 'Protected report preview failed.');
            $output->set_status_header(503)->set_output('Unable to generate report.');
        }
    }

    public function open_download(array $request, array $identity) {
        $request = $this->normalize($request);
        $scope = $this->authorize($request, $identity);
        if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
        return $this->render($request, $scope, '#', TRUE);
    }

    private function render(array $request, array $scope, $url, $download) {
        require_once APPPATH.'third_party/PHPExcel/PHPExcel.php';
        require_once APPPATH.'libraries/Report_data.php';
        require_once APPPATH.'libraries/Report_renderer.php';
        $this->close();
        $this->artifact = new Report_artifact($this->root);
        $renderer = new Report_renderer($this->ci, $request, $scope, $url, $download, $this->artifact);
        return $renderer->render();
    }

    public function close() {
        if ($this->artifact !== NULL) { $this->artifact->close(); }
        $this->artifact = NULL;
    }
}
