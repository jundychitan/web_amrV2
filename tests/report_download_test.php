<?php
error_reporting(E_ALL);
set_error_handler(function ($level, $message, $file, $line) {
    throw new ErrorException($message, 0, $level, $file, $line);
});
define('BASEPATH', dirname(__DIR__).'/system/');
define('APPPATH', dirname(__DIR__).'/application/');
define('FCPATH', dirname(__DIR__).'/');
date_default_timezone_set('Asia/Manila');
#[AllowDynamicProperties]
class CI_Model {}
require APPPATH.'libraries/Location_report.php';
require APPPATH.'models/Report_download_model.php';
require APPPATH.'models/Report_model.php';
class DownloadSession {
    public $data = array('user_id' => 1, 'currently_logged_in_as' => 'Admin');
    public function userdata($key) { return $this->data[$key] ?? NULL; }
    public function set_userdata($key, $value) { $this->data[$key] = $value; }
}
class DownloadResult {
    private $rows;
    public function __construct($rows) { $this->rows = $rows; }
    public function result_array() { return $this->rows; }
}
class DownloadDb {
    public $db_debug = TRUE;
    public $pdo;
    public $queries = array();
    public $fail = FALSE;
    public $throw = FALSE;
    public function __construct() {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec("CREATE TABLE user_tb (id INTEGER, user_type TEXT, user_access TEXT);
            INSERT INTO user_tb VALUES (1,'Admin','Selected'),(2,'BA','Selected'),
                (3,'RE','All'),(4,'Client','All'),(5,'BA','Selected');
            CREATE TABLE meter_site (id INTEGER, site_code TEXT, site_name TEXT, business_entity TEXT);
            INSERT INTO meter_site VALUES (1,'SITE','Site Name','Business'),(2,'OTHER','Other Site','Other');
            CREATE TABLE meter_site_user (user_id TEXT, meter_site_id INTEGER);
            INSERT INTO meter_site_user VALUES ('2',1);");
    }
    public function query($sql, $args) {
        $this->queries[] = array($sql, $args, $this->db_debug);
        if ($this->throw) { throw new RuntimeException('Private storage details'); }
        if ($this->fail) { return FALSE; }
        $statement = $this->pdo->prepare($sql);
        $statement->execute($args);
        return new DownloadResult($statement->fetchAll(PDO::FETCH_ASSOC));
    }
}
class DownloadSqlSpy {
    public $db_debug = TRUE;
    public $queries = array();
    public $fail = FALSE;
    public function query($sql, $args) {
        $this->queries[] = array($sql, $args, $this->db_debug);
        return $this->fail ? FALSE : new DownloadResult(array());
    }
}
class DownloadLoader {
    public function helper($name) {}
}
$assertions = 0;
function report_check($condition, $label) {
    $GLOBALS['assertions']++;
    if (!$condition) { throw new RuntimeException('FAILED: '.$label); }
}
function report_rejects($callback, $class = 'InvalidArgumentException') {
    try { $callback(); } catch (Throwable $error) {
        report_check($error instanceof $class, 'expected '.$class);
        return;
    }
    throw new RuntimeException('Expected rejection');
}
$report = new Location_report();
$session = new DownloadSession();
$identity = $report->identity($session);
report_check($identity === array('id' => 1, 'role' => 'Admin'), 'valid local-user identity');
foreach (array(NULL, 0, -1, TRUE, array(1), '1 OR 1=1', '99999999999') as $bad) {
    $session->data['user_id'] = $bad;
    report_check($report->identity($session) === NULL, 'invalid identities rejected');
}
$session->data['user_id'] = 1;
$query = array('meter_name' => 'SITE', 'date_log' => '2026-11-01 - 2026-11-23',
               'meter_role' => 'Client Meter', 'sap_info' => 'No', 'building_list' => 'All');
$request = $report->parse($query);
foreach (array(
    array('date_log' => '2026-02-30 - 2026-03-01'),
    array('date_log' => '2026-11-23 - 2026-11-01'),
    array('date_log' => '2024-01-01 - 2026-01-01'),
    array('date_log' => array('bad')), array('meter_name' => ''),
    array('meter_name' => "SITE\r\nInjected: value"), array('meter_name' => "\xff"),
    array('meter_role' => 'Admin'), array('sap_info' => 'Maybe'),
    array('building_list' => array('All')), array('file_name' => '../../etc/passwd'),
) as $invalid) {
    report_rejects(function () use ($report, $query, $invalid) { $report->parse(array_merge($query, $invalid)); });
}
$token = $report->register($session, $request, $identity, 1000);
report_check((bool) preg_match('/\A[a-f0-9]{64}\z/', $token), 'random opaque token');
report_check($report->resolve($session, $token, $identity, 4599) === $request, 'token valid before expiry');
report_check($report->resolve($session, $token, $identity, 4600) === NULL, 'token expires exactly at limit');
report_check($report->resolve(new DownloadSession(), $token, $identity, 1000) === NULL,
    'same user in another browser cannot use the token');
report_check($report->resolve($session, $token, array('id' => 2, 'role' => 'Admin'), 1000) === NULL,
    'different user cannot use copied metadata');
report_check($report->resolve($session, $token, array('id' => 1, 'role' => 'BA'), 1000) === NULL,
    'role change invalidates token');
foreach (array('../../etc/passwd', array($token), $token."\n", strtoupper($token), str_repeat('f', 64)) as $bad) {
    report_check($report->resolve($session, $bad, $identity, 1000) === NULL, 'invalid token/path rejected');
}
for ($i = 0; $i < Location_report::MAX_REQUESTS; $i++) {
    $report->register($session, $request, $identity, 1000);
}
report_check(count($session->data[Location_report::SESSION_KEY]) === 20, 'registry is bounded');
report_check($report->resolve($session, $token, $identity, 1000) === NULL, 'oldest request evicted');
$fresh = $report->register($session, $request, $identity, 5000);
report_check(count($session->data[Location_report::SESSION_KEY]) === 1, 'expired registry entries removed');
$session->data[Location_report::SESSION_KEY][$fresh]['request']['site'] = array('bad');
report_check($report->resolve($session, $fresh, $identity, 5000) === NULL, 'corrupt stored filters rejected');

$access = new Report_download_model();
$access->db = new DownloadDb();
report_check($access->authorized_site(1, 'Admin', 'OTHER')['id'] === 2, 'Admin retains global site access');
report_check($access->authorized_site(2, 'BA', 'SITE')['id'] === 1, 'selected local-user site grant allowed');
report_check($access->authorized_site(2, 'BA', 'OTHER') === NULL, 'cross-site access denied');
report_check($access->authorized_site(3, 'RE', 'OTHER')['id'] === 2, 'current All permission honored');
report_check($access->authorized_site(4, 'Client', 'SITE') === NULL, 'client role cannot export site-wide data');
report_check($access->authorized_site(1, 'RE', 'SITE') === NULL, 'stale session role rejected');
report_check($access->authorized_site(999, 'Admin', 'SITE') === NULL, 'deleted account rejected');
report_check($access->authorized_site(array(1), 'Admin', 'SITE') === NULL, 'array user IDs rejected');
report_check($access->authorized_site(1, 'Admin', array('SITE')) === NULL, 'array sites rejected');
$access->db->pdo->exec("INSERT INTO meter_site VALUES (3,'DUP','Duplicate','Business'),(4,'DUP','Duplicate','Business')");
report_check($access->authorized_site(1, 'Admin', 'DUP') === NULL, 'ambiguous site code denied');
$access->db->pdo->exec("DELETE FROM meter_site_user WHERE user_id='2'");
report_check($access->authorized_site(2, 'BA', 'SITE') === NULL, 'revoked site grant immediately rejected');
$access->db->pdo->exec("UPDATE user_tb SET user_access='Selected' WHERE id=3");
report_check($access->authorized_site(3, 'RE', 'OTHER') === NULL, 'revoked All permission rejected');
report_check($access->authorized_site(1, 'Admin', "' OR 1=1 --") === NULL, 'site injection is bound as data');
report_check($access->db->db_debug === TRUE, 'database debug restored');
foreach (array('fail', 'throw') as $mode) {
    $access->db->$mode = TRUE;
    report_rejects(function () use ($access) { $access->authorized_site(1, 'Admin', 'SITE'); }, 'RuntimeException');
    report_check($access->db->db_debug === TRUE, 'database debug restored on failure');
    $access->db->$mode = FALSE;
}

$model = (new ReflectionClass('Report_model'))->newInstanceWithoutConstructor();
$model->load = new DownloadLoader();
$model->db = new DownloadSqlSpy();
$attack = "quoted' OR 1=1 --";
$model->meter_location_report_query_procedure_limit($attack, '2026-11-01', '2026-11-23',
                                                  'Client Meter', 'No', $attack);
list($sql, $bindings, $debug) = $model->db->queries[0];
report_check(strpos($sql, $attack) === FALSE && substr_count($sql, '?') === count($bindings),
    'Location filters never appear directly in SQL');
report_check(count($bindings) === 11 && $bindings[0] === $attack && $bindings[10] === $attack,
    'site and building parameter order preserved');
report_check($bindings[1] === '2026-10-31 23:55:00' && $bindings[6] === '2026-11-23 00:10:00',
    'existing reading window preserved');
report_check(strpos($sql, 'LIMIT 5001') !== FALSE && !$debug && $model->db->db_debug,
    'query bounded and database errors private');
$model->db->fail = TRUE;
report_rejects(function () use ($model) {
    $model->meter_location_report_query_procedure_limit('SITE', '2026-11-01', '2026-11-23',
                                                      'Client Meter', 'No', 'All');
}, 'RuntimeException');
report_check($model->db->db_debug === TRUE, 'reading-query debug restored after error');

$records = array(array('measuring_point' => '=2+2', 'customer_name' => '<script>bad</script>電',
    'meter_name' => '000123', 'rtu_sn_number' => 'GW', 'building' => '01', 'physical_location' => 'Floor',
    'min_wh_total' => '1000.25', 'max_wh_total' => '2500.75', 'meter_multiplier' => '2',
    'date_start' => '2026-11-01 00:00:00', 'date_end' => '2026-11-23 00:00:00'));
$rows = $report->rows($records);
report_check($rows[0][11] === 3001.0 && $rows[0][10] === 2.0, 'raw numeric calculation and multiplier');
$fractional = $records;
$fractional[0]['min_wh_total'] = '100.123';
$fractional[0]['max_wh_total'] = '100.127';
$fractional[0]['meter_multiplier'] = '1.5';
$legacy_consumption = (float) number_format(
    ((float) number_format(100.127, 2, '.', '') - (float) number_format(100.123, 2, '.', '')) * 1.5,
    2, '.', '');
report_check($report->rows($fractional)[0][11] === $legacy_consumption,
    'legacy two-decimal reading and per-row consumption rounding preserved');
$fractional[0]['meter_multiplier'] = '0.0001';
report_check($report->rows($fractional)[0][10] === 0.0001, 'fractional multiplier precision retained');
$zero = $records;
$zero[0]['min_wh_total'] = 0;
report_check($report->rows($zero)[0][11] === 0.0, 'missing-start reading policy preserved');
$bad = $records;
$bad[0]['max_wh_total'] = 'not a number';
report_rejects(function () use ($report, $bad) { $report->rows($bad); }, 'UnexpectedValueException');
report_rejects(function () use ($report, $records) {
    $report->rows(array_fill(0, 5001, $records[0]));
}, 'LengthException');
$site = array('id' => 1, 'site_code' => 'SITE', 'site_name' => '<b>Site</b>', 'business_entity' => '=DANGER');
$html = $report->preview($site, $rows, $request, '/amr/index.php/report_download/index/token');
report_check(strpos($html, '<script>bad</script>') === FALSE && strpos($html, '&lt;script&gt;') !== FALSE,
    'preview text escaped');
report_check(strpos($html, '/reports/') === FALSE && strpos($html, 'report_download/index/') !== FALSE,
    'preview only links through the protected endpoint');

$temporary = sys_get_temp_dir().DIRECTORY_SEPARATOR.'amr-download-test-'.bin2hex(random_bytes(8));
mkdir($temporary, 0700);
$export = new Location_report(array('temporary_root' => $temporary));
try {
    $download = $export->open_download($site, $rows, $request);
    $bytes = stream_get_contents($download['stream']);
    report_check(strlen($bytes) === $download['size'] && substr($bytes, 0, 2) === 'PK', 'valid ZIP bytes');
    report_check(count(glob($temporary.'/amr-location-*')) === 1, 'one private per-request directory');
    $export->close();
    report_check(glob($temporary.'/amr-location-*') === array(), 'temporary export removed after close');
    $inspect = $temporary.'/inspect.xlsx';
    file_put_contents($inspect, $bytes);
    $book = PHPExcel_IOFactory::createReader('Excel2007')->load($inspect);
    $sheet = $book->getActiveSheet();
    report_check($sheet->getCell('B10')->getValue() === '=2+2'
        && $sheet->getCell('B10')->getDataType() === PHPExcel_Cell_DataType::TYPE_STRING, 'formula text is literal');
    report_check($sheet->getCell('D10')->getValue() === '000123', 'meter leading zeros retained');
    report_check((float) $sheet->getCell('L10')->getValue() === 2.0, 'multiplier is not duplicate end reading');
    report_check((float) $sheet->getCell('M10')->getValue() === 3001.0
        && (float) $sheet->getCell('B5')->getValue() === 3001.0, 'workbook and preview totals agree');
    $book->disconnectWorksheets();
    unlink($inspect);
    $invalid_rows = $rows;
    $invalid_rows[0][0] = new stdClass();
    report_rejects(function () use ($export, $site, $invalid_rows, $request) {
        $export->open_download($site, $invalid_rows, $request);
    }, 'Error');
    report_check(glob($temporary.'/amr-location-*') === array(), 'writer errors leave no temporary exports');
    $unsafe = new Location_report(array('temporary_root' => FCPATH));
    report_rejects(function () use ($unsafe, $site, $rows, $request) {
        $unsafe->open_download($site, $rows, $request);
    }, 'RuntimeException');
} finally {
    $export->close();
    foreach (glob($temporary.'/*') as $file) { if (is_file($file)) { unlink($file); } }
    rmdir($temporary);
}
print('PASS: '.$assertions." protected Location report assertions (disposable fixtures only).\n");
