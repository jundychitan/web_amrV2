<?php
error_reporting(E_ALL);
set_error_handler(function ($level, $message, $file, $line) {
    throw new ErrorException($message, 0, $level, $file, $line);
});
define('BASEPATH', dirname(__DIR__).'/system/');
define('APPPATH', dirname(__DIR__).'/application/');
define('FCPATH', dirname(__DIR__).'/');
#[AllowDynamicProperties] class CI_Model {}
function &get_instance() { return $GLOBALS['export_ci']; }
require APPPATH.'libraries/Location_report.php';
require APPPATH.'libraries/Report_exports.php';
require APPPATH.'libraries/Report_data.php';
require APPPATH.'models/Report_download_model.php';
require APPPATH.'models/Report_model.php';
class ExportSession {
    public $data = array('user_id' => 1, 'currently_logged_in_as' => 'Admin');
    public function userdata($key) { return $this->data[$key] ?? NULL; }
    public function set_userdata($key, $value) { $this->data[$key] = $value; }
}
class ExportLoader { public function library($name) {} public function model($name) {} public function helper($name) {} }
class ExportResult {
    private $rows;
    public function __construct($rows = array()) { $this->rows = $rows; }
    public function result_array() { return $this->rows; }
    public function row_array() { return $this->rows[0] ?? array(); }
    public function num_rows() { return count($this->rows); }
}
class ExportDatabase {
    public $db_debug = TRUE;
    public $queries = array();
    public $pdo;
    public function __construct() {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec("CREATE TABLE user_tb(id INTEGER,user_type TEXT,user_access TEXT);
            INSERT INTO user_tb VALUES(1,'Admin','Selected'),(2,'BA','Selected'),(3,'RE','All'),(4,'Client','All');
            CREATE TABLE meter_site(id INTEGER,site_code TEXT,site_name TEXT,business_entity TEXT);
            INSERT INTO meter_site VALUES(1,'SITE','Site','Business'),(2,'OTHER','Other','Business');
            CREATE TABLE meter_site_user(user_id TEXT,meter_site_id INTEGER); INSERT INTO meter_site_user VALUES('2',1);
            CREATE TABLE meter_details(id INTEGER,meter_name TEXT,meter_site_id INTEGER,meter_site_name TEXT);
            INSERT INTO meter_details VALUES(10,'000123',1,'SITE'),(20,'000123',2,'OTHER');
            CREATE TABLE meter_rtu(id INTEGER,rtu_site_id INTEGER); INSERT INTO meter_rtu VALUES(42,1),(43,2);
            CREATE TABLE user_client_meter_access(user_id INTEGER,meter_id INTEGER);
            INSERT INTO user_client_meter_access VALUES(4,10);");
    }
    public function query($sql, $args = array()) {
        $this->queries[] = array($sql, $args);
        $statement = $this->pdo->prepare($sql);
        $statement->execute($args);
        return new ExportResult($statement->fetchAll(PDO::FETCH_ASSOC));
    }
}
class ExportSpy {
    public $db_debug = TRUE;
    public $queries = array();
    public function escape($value) { return "'".str_replace("'", "''", $value)."'"; }
    public function query($sql, $args = array()) {
        $this->queries[] = $sql;
        return new ExportResult();
    }
}
class ExportInput { public function post($key) { return '000123'; } }
$assertions = 0;
function export_check($value, $label) {
    $GLOBALS['assertions']++;
    if (!$value) { throw new RuntimeException('FAILED: '.$label); }
}
function export_rejects($callback, $class) {
    try { $callback(); } catch (Throwable $error) {
        export_check($error instanceof $class, 'expected '.$class);
        return;
    }
    throw new RuntimeException('Expected rejection');
}
$ci = new stdClass();
$ci->load = new ExportLoader();
$ci->session = new ExportSession();
$ci->location_report = new Location_report();
$ci->report_download_model = new Report_download_model();
$ci->report_download_model->db = new ExportDatabase();
$GLOBALS['export_ci'] = $ci;
$service = new Report_exports();
$meter = array('location_id'=>'SITE','meter_name'=>'000123','date_log'=>'2026-11-01 - 2026-11-02');
export_check(count(Report_exports::KINDS) === 12, 'all remaining report families inventoried');
foreach (array(
    array('unknown', array()), array('raw', array_merge($meter, array('file_name'=>'../../etc/passwd'))),
    array('raw', array_merge($meter, array('meter_name'=>array('000123')))),
    array('raw', array_merge($meter, array('date_log'=>'2026-02-30 - 2026-03-01'))),
    array('sap', array('meter_name'=>'SITE','date_start'=>'2026-11-01','meter_role'=>'Admin')),
    array('offline_meters', array('site_id'=>'1 OR 1=1','rtu_id'=>'0')),
    array('offline_meters', array('site_id'=>'0','rtu_id'=>'0')),
) as $case) {
    export_rejects(function () use ($service, $case) { $service->parse(...$case); }, 'InvalidArgumentException');
}
export_rejects(function () use ($service, $meter) {
    $service->parse('fifteen', array_merge($meter, array('date_log'=>'2024-01-01 - 2026-01-01')));
}, 'LengthException');
$request = $service->parse('raw', $meter);
$identity = array('id'=>1,'role'=>'Admin');
$registry = new Report_requests();
$token = $registry->register($ci->session, $request, $identity, 1000);
export_check($registry->resolve($ci->session, $token, $identity, 4599) === $request, 'owned token resolves');
export_check($registry->resolve($ci->session, $token, $identity, 4600) === NULL, 'token expires at one hour');
export_check($registry->resolve(new ExportSession(), $token, $identity, 1000) === NULL, 'other browser denied');
export_check($registry->resolve($ci->session, $token, array('id'=>2,'role'=>'Admin'), 1000) === NULL, 'other owner denied');
for ($i=0;$i<21;$i++) { $registry->register($ci->session, $request, $identity, 1000); }
export_check(count($ci->session->data[Report_requests::KEY]) === 20, 'registry bounded to 20');
export_check($service->authorize($request, array('id'=>4,'role'=>'Client'))['id'] === 1, 'explicit client meter grant allowed');
export_rejects(function () use ($service, $meter) {
    $service->authorize($service->parse('raw', array_merge($meter, array('location_id'=>'OTHER'))),
                        array('id'=>4,'role'=>'Client'));
}, 'Report_access_denied');
$all = $service->parse('offline_gateways', array('site_id'=>'0'));
export_check($service->authorize($all, $identity)['all_sites'], 'Admin global report allowed');
export_check($service->authorize($all, array('id'=>3,'role'=>'RE'))['all_sites'], 'current All permission allowed');
foreach (array(array('id'=>2,'role'=>'BA'),array('id'=>4,'role'=>'Client')) as $restricted) {
    export_rejects(function () use ($service, $all, $restricted) { $service->authorize($all, $restricted); },
                   'Report_access_denied');
}
export_rejects(function () use ($service) {
    $service->authorize($service->parse('offline_meters', array('site_id'=>'1','rtu_id'=>'43')),
                        array('id'=>1,'role'=>'Admin'));
}, 'Report_access_denied');
$ci->report_download_model->db->pdo->exec('DELETE FROM user_client_meter_access');
export_rejects(function () use ($service, $request) {
    $service->authorize($request, array('id'=>4,'role'=>'Client'));
}, 'Report_access_denied');

$model = (new ReflectionClass('Report_model'))->newInstanceWithoutConstructor();
$model->load = new ExportLoader();
$model->input = new ExportInput();
$model->db = new ExportSpy();
$attack = "SITE' OR 1=1 --";
foreach (array('meter_sap_report_query','meter_sap_report_query_robinsons','meter_sap_report_query_old_format') as $method) {
    $model->$method($attack, 'Client Meter', '2026-11-01', $attack);
    $sql = end($model->db->queries);
    export_check(strpos($sql, $model->db->escape($attack)) !== FALSE && strpos($sql, $attack) === FALSE,
                 'SAP site/building escaped');
    export_check(strpos($sql, 'LIMIT 5001') !== FALSE, 'SAP result bounded');
}
$model->hourly_query('000123','2026-11-01 00','SITE');
export_check(strpos(end($model->db->queries), "b.location = 'SITE'") !== FALSE, 'hourly end reading is site-scoped');
$facade = new Report_data($model, $ci->report_download_model, array('id'=>1,'site_code'=>'SITE'), $request);
export_rejects(function () use ($facade) { $facade->get_selected_site_by_code('OTHER'); }, 'Report_access_denied');
export_rejects(function () use ($facade) { $facade->offline_gateway('2026-11-01'); }, 'Report_access_denied');
export_rejects(function () use ($facade) { $facade->delete_user(1); }, 'LogicException');

$temporary = sys_get_temp_dir().DIRECTORY_SEPARATOR.'amr-artifact-tests-'.bin2hex(random_bytes(8));
mkdir($temporary, 0700);
$artifact = new Report_artifact($temporary);
try {
    $file = $artifact->write('txt', function ($path) { file_put_contents($path, 'synthetic'); });
    export_check(stream_get_contents($file['stream']) === 'synthetic', 'artifact contains generated data only');
    $artifact->close();
    export_check(glob($temporary.'/*') === array(), 'artifact cleanup removes private directory');
    export_rejects(function () use ($artifact) { $artifact->write('php', function ($path) {}); }, 'InvalidArgumentException');
    export_rejects(function () use ($artifact) {
        $artifact->write('txt', function ($path) { file_put_contents($path, 'partial'); throw new RuntimeException('synthetic'); });
    }, 'RuntimeException');
    export_check(glob($temporary.'/*') === array(), 'writer failure leaves no artifacts');
    export_rejects(function () use ($artifact) {
        $artifact->write('txt', function ($path) {
            $stream = fopen($path, 'wb');
            ftruncate($stream, Report_artifact::MAX_BYTES + 1);
            fclose($stream);
        });
    }, 'LengthException');
    export_check(glob($temporary.'/*') === array(), 'oversize artifact removed');
} finally { $artifact->close(); rmdir($temporary); }
require_once APPPATH.'third_party/PHPExcel/PHPExcel.php';
require_once APPPATH.'libraries/Report_renderer.php';
$renderer = (new ReflectionClass('Report_renderer'))->newInstanceWithoutConstructor();
(new ReflectionProperty('Report_renderer', 'request'))->setValue($renderer, $request);
$name = (new ReflectionMethod('Report_renderer', 'attachment_name'))->invoke($renderer, "../bad\r\nHeader: value.csv");
export_check((bool) preg_match('/\A[A-Za-z0-9 ._-]+\.xlsx\z/', $name),
    'display filenames cannot inject headers or choose output types');
$plain = (new ReflectionMethod('Report_renderer', 'sheet_title'))->invoke($renderer, 'Existing', 0);
$duplicate = (new ReflectionMethod('Report_renderer', 'sheet_title'))->invoke($renderer, 'Existing', 1);
export_check($plain === 'Existing' && $duplicate !== $plain, 'valid existing sheet names retained and duplicates distinguished');
$csv = (new ReflectionMethod('Report_renderer', 'csv_row'))->invoke(
    $renderer, array('=2+2', "\xEF\xBB\xBF=cmd", 'Client, "Name"', '-1', "\t@cmd"));
$fields = str_getcsv($csv, ',', '"', '');
export_check($fields[0] === "'=2+2" && $fields[1][0] === "'" && $fields[4][0] === "'",
    'CSV neutralizes formula prefixes including BOM and whitespace');
export_check($fields[2] === 'Client, "Name"' && $fields[3] === '-1', 'CSV quotes data without corrupting numbers');
$fixed = (new ReflectionMethod('Report_renderer', 'fixed'))->invoke($renderer, "Client\nInjected", 20);
export_check(strpos($fixed, "\n") === FALSE, 'fixed-width SAP data cannot inject rows');
$title = (new ReflectionMethod('Report_renderer', 'sheet_title'))->invoke($renderer, str_repeat('Long[]:/Name', 6), 10);
export_check(mb_strlen($title) <= 31 && !preg_match('/[\[\]:\/]/', $title), 'sheet titles safe and bounded');
$old_binder = PHPExcel_Cell::getValueBinder();
$book = new PHPExcel();
try {
    PHPExcel_Cell::setValueBinder(new Report_value_binder());
    $sheet = $book->getActiveSheet();
    $sheet->setCellValue('A1', '=2+2');
    $sheet->setCellValue('A2', '-1');
    $sheet->setCellValue('A3', '000123');
    export_check($sheet->getCell('A1')->getDataType() === PHPExcel_Cell_DataType::TYPE_STRING
        && $sheet->getCell('A2')->getDataType() === PHPExcel_Cell_DataType::TYPE_NUMERIC
        && $sheet->getCell('A3')->getValue() === '000123', 'binder preserves safe types and serial zeros');
} finally { PHPExcel_Cell::setValueBinder($old_binder); $book->disconnectWorksheets(); }
print('PASS: '.$assertions." generalized report security assertions (isolated fixtures).\n");
