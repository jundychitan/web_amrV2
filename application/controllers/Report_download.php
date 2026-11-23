<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Report_download extends CI_Controller {
    private $download_stream = NULL;

    public function __construct() {
        parent::__construct();
        $this->load->library('session');
        $this->load->library('location_report');
        $this->load->model('report_download_model');
        $this->load->model('Report_model');
        $this->load->library('report_exports');
    }

    public function index($token = NULL) {
        $this->output->set_header('Cache-Control: private, no-store, max-age=0')
            ->set_header('Pragma: no-cache')->set_header('Expires: 0')
            ->set_header('X-Content-Type-Options: nosniff')->set_header('Referrer-Policy: no-referrer');
        $this->output->enable_profiler(FALSE);
        $this->output->parse_exec_vars = FALSE;
        if ($this->input->method(TRUE) !== 'GET') {
            $this->output->set_header('Allow: GET');
            $this->error(405, 'GET required.');
            return;
        }
        $identity = $this->location_report->identity($this->session);
        if ($identity === NULL) {
            $this->error(401, 'Login required.');
            return;
        }
        if ($this->input->get(NULL, FALSE)) {
            $this->error(400, 'Unexpected download parameters.');
            return;
        }
        $request = $this->location_report->resolve($this->session, $token, $identity);
        $generic = FALSE;
        if ($request === NULL) {
            $request = $this->report_exports->resolve($token, $identity);
            $generic = $request !== NULL;
        }
        if ($request === NULL) {
            $this->error(404, 'Report unavailable. Generate the report again.');
            return;
        }
        try {
            $download = $generic ? $this->report_exports->open_download($request, $identity)
                                 : $this->location_download($request, $identity);
            $this->download_stream = $download['stream'];
            $this->output->set_status_header(200)
                ->set_header('Content-Type: '.$download['mime'])
                ->set_header('Content-Disposition: attachment; filename="'.$download['filename'].'"')
                ->set_header('Content-Length: '.$download['size'])->set_output('');
        } catch (Report_access_denied $error) {
            $this->report_exports->close();
            $this->error(403, 'Report access denied.');
        } catch (Report_unavailable $error) {
            $this->report_exports->close();
            $this->error(404, 'Report unavailable. Generate the report again.');
        } catch (LengthException $error) {
            $this->location_report->close();
            $this->report_exports->close();
            $this->error(422, 'Report is too large. Choose a narrower filter.');
        } catch (Throwable $error) {
            $this->location_report->close();
            $this->report_exports->close();
            log_message('error', 'Protected report download failed.');
            $this->error(503, 'Unable to generate the report. Please try again later.');
        }
    }

    private function location_download(array $request, array $identity) {
        $site = $this->report_download_model->authorized_site($identity['id'], $identity['role'], $request['site']);
        if ($site === NULL) { throw new Report_access_denied('Report access denied.'); }
        $records = $this->Report_model->meter_location_report_query_procedure_limit(
            $site['site_code'], $request['from'], $request['to'],
            $request['meter_role'], $request['sap_info'], $request['building']);
        if (!$records) { throw new Report_unavailable('No report rows.'); }
        $rows = $this->location_report->rows($records);
        if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
        return $this->location_report->open_download($site, $rows, $request)
            + array('mime' => Location_report::MIME, 'filename' => 'Location-report.xlsx');
    }

    private function error($status, $message) {
        $this->output->set_content_type('text/plain', 'utf-8')
            ->set_status_header($status)->set_output($message);
    }

    // CodeIgniter calls this after sending output headers. Underscore methods
    // are not routable actions. No workbook bytes enter CI's HTML processing.
    public function _output($output) {
        if (is_resource($this->download_stream)) {
            try {
                fpassthru($this->download_stream);
            } finally {
                $this->location_report->close();
                $this->report_exports->close();
                $this->download_stream = NULL;
            }
        } else {
            echo $output;
        }
    }
}
