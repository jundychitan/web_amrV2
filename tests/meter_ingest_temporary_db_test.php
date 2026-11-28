<?php
// Operator-only test. Every ingestion table is shadowed by a connection-local
// temporary table before store() is called. No application config is loaded.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
error_reporting(E_ALL);
ini_set('display_errors', '0');
set_error_handler(function ($level, $message, $file, $line) {
    throw new ErrorException('PHP diagnostic during isolated ingestion test.', 0, $level, $file, $line);
});
function log_message($level, $message) {}
function is_php($version) { return version_compare(PHP_VERSION, $version, '>='); }
function show_error($message, $status = 500) { throw new RuntimeException('Framework DB operation failed.'); }
function &get_instance() { return $GLOBALS['ingest_test_ci']; }
function ensure($condition, $label) {
    if (!$condition) { throw new RuntimeException($label); }
    $GLOBALS['assertions']++;
}
function query_rows($db, $sql, $bindings = array()) {
    $result = $db->query($sql, $bindings);
    if ($result === false) { throw new RuntimeException('Fixture query failed.'); }
    return $result->result_array();
}
$source = realpath($argv[1] ?? '');
if ($source === false || !is_file($source.'/application/models/Meter_ingest_model.php')) {
    fwrite(STDERR, "Supply the verified target worktree.\n"); exit(2);
}
define('BASEPATH', $source.'/system/');
define('APPPATH', $source.'/application/');
define('ENVIRONMENT', 'testing');
require BASEPATH.'core/Common.php';
require BASEPATH.'core/Model.php';
require BASEPATH.'database/DB.php';
require APPPATH.'libraries/Meter_reading_payload.php';
require APPPATH.'models/Meter_ingest_model.php';
$db = null;
$created = array();
$assertions = 0;
$status = 1;
$tables = array('live_meter_data', 'meter_data', 'meter_site', 'meter_details', 'meter_rtu');
$meter = 'AMRTEST_'.bin2hex(random_bytes(6));
try {
    if (PHP_OS_FAMILY !== 'Linux' || !function_exists('posix_geteuid') || posix_geteuid() !== 0) {
        throw new RuntimeException('Root Unix-socket test account required.');
    }
    $db =& DB(array('dbdriver' => 'mysqli', 'hostname' => 'localhost', 'username' => 'root',
        'password' => '', 'database' => 'meter_reading', 'pconnect' => false, 'db_debug' => false,
        'char_set' => 'utf8', 'dbcollat' => 'utf8_general_ci', 'stricton' => true,
        'save_queries' => false, 'failover' => array()), true);
    ensure((bool) $db->conn_id, 'Root socket connection unavailable.');
    $identity = query_rows($db, 'SELECT DATABASE() AS db, VERSION() AS version')[0];
    ensure($identity['db'] === 'meter_reading' && str_starts_with($identity['version'], '11.8.')
        && stripos($identity['version'], 'MariaDB') !== false, 'Wrong test server.');
    foreach ($tables as $table) {
        $engine = query_rows($db, 'SELECT ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', array('meter_reading', $table));
        ensure(count($engine) === 1 && $engine[0]['ENGINE'] === 'InnoDB', 'Ingestion table must be transactional.');
    }
    foreach (array('live_meter_data', 'meter_data') as $table) {
        ensure((int) query_rows($db, 'SELECT COUNT(*) AS n FROM `'.$table.'` WHERE meter_id = ?', array($meter))[0]['n'] === 0,
            'Synthetic test identity collision.');
    }
    $definitions = array();
    foreach ($tables as $table) {
        // Capture permanent definitions before any table is shadowed. MariaDB
        // rejects CREATE TEMPORARY t LIKE db.t with duplicate alias error 1066.
        $definition = query_rows($db, 'SHOW CREATE TABLE `meter_reading`.`'.$table.'`')[0]['Create Table'];
        $definitions[$table] = preg_replace('/\ACREATE TABLE `'.preg_quote($table, '/').'`/',
            'CREATE TEMPORARY TABLE `'.$table.'`', $definition, 1, $replaced);
        ensure($replaced === 1, 'Expected exact permanent table definition.');
    }
    foreach ($tables as $table) {
        $cloned = $db->simple_query($definitions[$table]);
        if (!$cloned) {
            $error = $db->error();
            $detail = '';
            // Only metadata identifiers from a fixed CREATE TEMPORARY statement,
            // never a reading, credential, or arbitrary database exception text.
            if (preg_match("/Invalid default value for '([A-Za-z0-9_]+)'/", $error['message'], $match)) {
                $detail = ' invalid default column '.$match[1];
            }
            throw new RuntimeException('Cannot create isolated shadow '.$table
                .'; MariaDB code '.(int) $error['code'].$detail.'.');
        }
        ensure($cloned, 'Isolated shadow created.');
        $created[$table] = true;
        ensure((int) query_rows($db, 'SELECT COUNT(*) AS n FROM `'.$table.'`')[0]['n'] === 0,
            'Shadow must start empty.');
    }
    ensure(count($created) === count($tables), 'All write targets must be shadowed.');
    $GLOBALS['ingest_test_ci'] = (object) array('db' => $db);
    $parser = new Meter_reading_payload();
    $model = new Meter_ingest_model();
    $post = array('save_to_meter_data' => '0', 'location' => 'AMR_TEST', 'meter_id' => $meter,
        'datetime' => '2030-01-01 00:00:00', 'watt' => '10', 'wh_total' => '');
    $reading = $parser->parse($post);
    ensure($reading['data']['wh_total'] === 0.0, 'Blank numeric default.');
    ensure($model->store($reading), 'Initial live store.');
    ensure((int) query_rows($db, 'SELECT COUNT(*) AS n FROM live_meter_data')[0]['n'] === 1, 'One live row.');
    ensure((int) query_rows($db, 'SELECT COUNT(*) AS n FROM meter_data')[0]['n'] === 0, 'Live mode does not create history.');
    $post['datetime'] = '2030-01-01 00:01:00';
    $post['watt'] = '20';
    ensure($model->store($parser->parse($post)), 'Newer live store.');
    ensure((float) query_rows($db, 'SELECT watt FROM live_meter_data')[0]['watt'] === 20.0, 'Newer reading replaces cache.');
    $post['datetime'] = '2029-01-01 00:00:00';
    $post['watt'] = '5';
    $post['save_to_meter_data'] = '1';
    ensure($model->store($parser->parse($post)), 'Backfilled history store.');
    ensure((int) query_rows($db, 'SELECT COUNT(*) AS n FROM meter_data')[0]['n'] === 1, 'History row inserted.');
    ensure((float) query_rows($db, 'SELECT watt FROM live_meter_data')[0]['watt'] === 20.0, 'Older reading preserves newer cache.');
    $post['datetime'] = '2030-01-01 00:01:00';
    $post['watt'] = '30';
    ensure($model->store($parser->parse($post)), 'Equal-time history store.');
    ensure((float) query_rows($db, 'SELECT watt FROM live_meter_data')[0]['watt'] === 30.0, 'Equal-time cache update.');
    ensure((int) query_rows($db, 'SELECT COUNT(*) AS n FROM live_meter_data')[0]['n'] === 1, 'Unique cache invariant.');
    foreach (array(array('wh_total', 'not-numeric'), array('meter_id', '')) as $invalid) {
        $bad = $post; $bad[$invalid[0]] = $invalid[1];
        $rejected = false;
        try { $parser->parse($bad); } catch (InvalidArgumentException $expected) { $rejected = true; }
        ensure($rejected, 'Malformed reading must be rejected.');
    }
    // Force a failure on the final metadata update, AFTER the live upsert.
    ensure($db->simple_query('DROP TEMPORARY TABLE meter_site'), 'Drop only our temporary site table.');
    unset($created['meter_site']);
    ensure($db->simple_query('CREATE TEMPORARY TABLE meter_site
        (id INT PRIMARY KEY, site_code VARCHAR(30)) ENGINE=InnoDB'), 'Fault-injection shadow.');
    $created['meter_site'] = true;
    $post['datetime'] = '2031-01-01 00:00:00';
    $post['watt'] = '99';
    $post['save_to_meter_data'] = '1';
    ensure($model->store($parser->parse($post)) === false, 'Storage failure is returned.');
    ensure((float) query_rows($db, 'SELECT watt FROM live_meter_data')[0]['watt'] === 30.0, 'Failed store rolls back live upsert.');
    ensure((int) query_rows($db, 'SELECT COUNT(*) AS n FROM meter_data')[0]['n'] === 2, 'Failed store rolls back history.');
    foreach (array_keys($created) as $table) {
        ensure($db->simple_query('DROP TEMPORARY TABLE `'.$table.'`'), 'Remove only temporary shadow.');
        unset($created[$table]);
    }
    foreach (array('live_meter_data', 'meter_data') as $table) {
        ensure((int) query_rows($db, 'SELECT COUNT(*) AS n FROM `'.$table.'` WHERE meter_id = ?', array($meter))[0]['n'] === 0,
            'No synthetic production rows.');
    }
    echo 'PASS: '.$assertions." isolated MariaDB ingestion assertions; no permanent data changed.\n";
    $status = 0;
} catch (Throwable $error) {
    $label = get_class($error) === 'RuntimeException' ? $error->getMessage() : get_class($error);
    fwrite(STDERR, "STOP: isolated MariaDB ingestion validation failed: ".$label."; no rollout permitted.\n");
} finally {
    if ($db !== null && $db->conn_id) {
        $db->simple_query('ROLLBACK');
        foreach (array_keys($created) as $table) { $db->simple_query('DROP TEMPORARY TABLE IF EXISTS `'.$table.'`'); }
        $db->close();
    }
}
exit($status);
