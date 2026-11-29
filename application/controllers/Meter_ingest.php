<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Meter_ingest extends CI_Controller {
    public function check_time() {
        $this->output->set_content_type('text/plain', 'utf-8');
        if ($this->input->method(TRUE) !== 'GET') {
            $this->output->set_status_header(405)->set_output('GET required');
            return;
        }
        $this->output->set_output(date('Y-m-d H:i:s'));
    }

    public function index() {
        $this->output->set_content_type('text/plain', 'utf-8');
        if ($this->input->method(TRUE) !== 'POST') {
            $this->output->set_status_header(405)->set_output('POST required');
            return;
        }
        $this->load->library('meter_reading_payload');
        $query = $this->input->get(NULL, FALSE);
        $post = $this->input->post(NULL, FALSE);
        // Some gateways send POST parameters in the URL. Body fields take precedence.
        $input = array_merge(is_array($query) ? $query : array(), is_array($post) ? $post : array());
        try {
            $reading = $this->meter_reading_payload->parse($input);
        } catch (InvalidArgumentException $error) {
            // Gateways resend every reading until they receive "OK", so rejecting a
            // corrupt record (e.g. wh_total=-inf after a failed meter read) jams the
            // gateway queue in an endless retry loop. Acknowledge it, store nothing,
            // and log a throttled summary instead of one line per retry.
            $this->discard($input, $error->getMessage());
            return;
        }
        $this->load->model('meter_ingest_model');
        if (!$this->meter_ingest_model->store($reading)) {
            log_message('error', 'Meter reading could not be stored.');
            $this->output->set_status_header(500)->set_output('Unable to store meter reading');
            return;
        }
        $this->output->set_output('OK, '.date('Y-m-d H:i:s'));
    }

    private function discard(array $input, $reason) {
        $this->load->library('meter_discard_log');
        $gateway = $this->input->ip_address();
        $suppressed = $this->meter_discard_log->record($gateway.'|'.$reason);
        if ($suppressed !== NULL) {
            $field = function ($key) use ($input) {
                return isset($input[$key]) ? Meter_discard_log::printable($input[$key]) : '<missing>';
            };
            log_message('error', sprintf(
                'Meter reading discarded (acknowledged, not stored): %s; gateway %s; location %s; meter %s; datetime %s; %d similar discards suppressed since last report',
                $reason, $gateway, $field('location'), $field('meter_id'), $field('datetime'), $suppressed
            ));
        }
        $this->output->set_output('OK, '.date('Y-m-d H:i:s'));
    }
}
