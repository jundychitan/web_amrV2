<?php
/**
 * Corrupt gateway readings are acknowledged ("OK") but never stored, and their
 * log lines are throttled. Offline: no database, disposable temp state file.
 */
define('BASEPATH', dirname(__DIR__).'/system/');
define('APPPATH', dirname(__DIR__).'/application/');
require APPPATH.'libraries/Meter_reading_payload.php';
require APPPATH.'libraries/Meter_discard_log.php';

$assertions = 0;
function check_discard($condition, $label) {
    global $assertions;
    if (!$condition) throw new RuntimeException('Failed: '.$label);
    $assertions++;
}

$state = tempnam(sys_get_temp_dir(), 'amr-discard-');
try {
    // --- Throttle ---------------------------------------------------------
    $log = new Meter_discard_log(array('path' => $state));
    $t = 1700000000;
    check_discard($log->record('gw|a', $t) === 0, 'first discard is logged');
    check_discard($log->record('gw|a', $t + 1) === NULL, 'repeat within window suppressed');
    check_discard($log->record('gw|a', $t + 599) === NULL, 'still suppressed before window ends');
    check_discard($log->record('gw|b', $t + 2) === 0, 'different reason logged separately');
    check_discard($log->record('gw|a', $t + 600) === 2, 'window end reports suppressed count');
    check_discard($log->record('gw|a', $t + 601) === NULL, 'new window suppresses again');
    check_discard($log->record('gw|a', $t + 600 + 86401 + 600) === 0, 'idle key forgotten after a day');
    file_put_contents($state, '{"broken": 5, "x": {"last": 1}} not json');
    check_discard($log->record('gw|a', $t) === 0, 'corrupt state file recovers');
    file_put_contents($state, json_encode(array('junk' => 'x', 'partial' => array('last' => 1))));
    check_discard($log->record('gw|c', $t) === 0, 'malformed entries ignored');
    $stored = json_decode(file_get_contents($state), TRUE);
    check_discard(count($stored) === 1, 'malformed entries pruned');
    for ($i = 0; $i < 520; $i++) $log->record('gw|bulk'.$i, $t + $i);
    check_discard(count(json_decode(file_get_contents($state), TRUE)) <= 500, 'state size bounded');
    $missing = new Meter_discard_log(array('path' => sys_get_temp_dir().'/no-such-dir-'.uniqid().'/s.json'));
    check_discard(@$missing->record('gw|a', $t) === 0, 'unwritable state fails open (logs)');
    check_discard(Meter_discard_log::printable("AB\x01\xff") === 'AB\\x01\\xff', 'non-printable bytes escaped');
    check_discard(strlen(Meter_discard_log::printable(str_repeat('a', 100))) === 40, 'printable output bounded');

    // --- Parser rejects the corrupt record seen in production --------------
    $parser = new Meter_reading_payload();
    $good = array('save_to_meter_data' => '1', 'location' => 'MSITA', 'meter_id' => '75159913',
                  'datetime' => '2026-11-21 12:27:05', 'wh_total' => '12.5');
    check_discard($parser->parse($good)['data']['wh_total'] === 12.5, 'valid reading parses');
    foreach (array(array('wh_total', '-inf'), array('varh_total', 'nan'), array('meter_id', "\xff"),
                   array('meter_id', "7515\x009913"), array('location', "MS\x07ITA")) as $case) {
        $bad = $good; $bad[$case[0]] = $case[1];
        try { $parser->parse($bad); $accepted = TRUE; } catch (InvalidArgumentException $e) { $accepted = FALSE; }
        check_discard(!$accepted, 'corrupt '.$case[0].' rejected by parser');
    }

    // --- Controller: acknowledge, never store, throttle log ------------------
    #[\AllowDynamicProperties]
    class CI_Controller {}
    class Discard_input {
        public $verb = 'POST'; public $fields = array(); public $ip = '172.16.47.231';
        public function method($upper = FALSE) { return $this->verb; }
        public function get($k = NULL, $x = FALSE) { return array(); }
        public function post($k = NULL, $x = FALSE) { return $this->fields; }
        public function ip_address() { return $this->ip; }
    }
    class Discard_output {
        public $status = 200; public $body = '';
        public function set_content_type($t, $c = NULL) { return $this; }
        public function set_status_header($s) { $this->status = $s; return $this; }
        public function set_output($b) { $this->body = $b; return $this; }
    }
    class Discard_model { public $stored = array();
        public function store($r) { $this->stored[] = $r; return TRUE; } }
    class Discard_loader {
        public $owner; public $state;
        public function library($name) {
            if ($name === 'meter_reading_payload') $this->owner->meter_reading_payload = new Meter_reading_payload();
            if ($name === 'meter_discard_log') $this->owner->meter_discard_log = new Meter_discard_log(array('path' => $this->state));
        }
        public function model($name) { if (!isset($this->owner->meter_ingest_model)) $this->owner->meter_ingest_model = new Discard_model(); }
    }
    $GLOBALS['discard_logged'] = array();
    function log_message($level, $message) { $GLOBALS['discard_logged'][] = $message; }
    require APPPATH.'controllers/Meter_ingest.php';

    file_put_contents($state, '');
    $controller = new Meter_ingest();
    $controller->input = new Discard_input();
    $controller->output = new Discard_output();
    $controller->load = new Discard_loader();
    $controller->load->owner = $controller;
    $controller->load->state = $state;
    $controller->meter_ingest_model = new Discard_model();

    $corrupt = array('save_to_meter_data' => '1', 'location' => 'MSITA', 'meter_id' => "\xff",
                     'datetime' => '2026-11-21 12:27:05', 'wh_total' => '-inf');
    for ($i = 0; $i < 50; $i++) {
        $controller->input->fields = $corrupt;
        $controller->output = new Discard_output();
        $controller->index();
        check_discard($controller->output->status === 200 && strpos($controller->output->body, 'OK, ') === 0,
                      'corrupt reading acknowledged with OK');
    }
    check_discard(count($controller->meter_ingest_model->stored) === 0, 'corrupt reading never stored');
    check_discard(count($GLOBALS['discard_logged']) === 1, 'retry storm logged once');
    check_discard(strpos($GLOBALS['discard_logged'][0], 'meter \\xff') !== FALSE
                  && strpos($GLOBALS['discard_logged'][0], 'gateway 172.16.47.231') !== FALSE,
                  'log line names gateway and escaped meter');

    $controller->input->fields = $good;
    $controller->output = new Discard_output();
    $controller->index();
    check_discard($controller->output->status === 200 && count($controller->meter_ingest_model->stored) === 1,
                  'valid reading still stored');

    $controller->input->verb = 'GET';
    $controller->output = new Discard_output();
    $controller->index();
    check_discard($controller->output->status === 405, 'GET still rejected with 405');
} finally {
    @unlink($state);
}
echo "PASS: {$assertions} corrupt-reading discard assertions (offline; no database).\n";
