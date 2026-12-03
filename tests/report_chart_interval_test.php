<?php
// 15-minute demand chart: a period with one usable reading must plot 0, not crash.
error_reporting(E_ALL);
define('BASEPATH', dirname(__DIR__).'/system/');
#[AllowDynamicProperties] class CI_Controller { public function __construct() {} }
require dirname(__DIR__).'/application/controllers/Report_chart_action.php';
class ChartStub {
    public $rows;
    public function userdata($key) { return 'Admin'; }
    public function helper($name) {}
    public function post($key) {
        return $key === 'date' ? '2026-12-03 10:00:00 - 2026-12-03 10:45:00' : 'M1';
    }
    public function get_meter_info($meter, $site) {
        return array('customer_name' => 'C', 'meter_site_name' => 'S', 'meter_name' => 'M1', 'meter_multiplier' => 2);
    }
    public function fifteen_minutes_query($meter, $time, $site) { return array_shift($this->rows); }
}
function chart_row($min, $from, $max, $to) {
    return array('min_wh_total' => $min, 'min_datetime' => $from, 'max_wh_total' => $max, 'max_datetime' => $to);
}
$stub = new ChartStub();
$stub->rows = array(
    chart_row(NULL, NULL, 100, '2026-12-03 10:15:00'),                          // no earlier reading
    chart_row(100, '2026-12-03 10:15:00', 101, '2026-12-03 10:15:10'),          // seconds apart
    chart_row(100, '2026-12-03 10:15:00', 110, '2026-12-03 10:30:00'),          // normal: 10 / 0.25 h * 2
);
$chart = (new ReflectionClass('Report_chart_action'))->newInstanceWithoutConstructor();
$chart->session = $chart->load = $chart->input = $chart->Report_model = $stub;
ob_start();
$chart->meter_fifteen_report_post();
$values = array_map(function ($line) { return (float) explode("\t", $line)[1]; }, explode("\n", trim(ob_get_clean())));
if ($values !== array(0.0, 0.0, 80.0)) { throw new RuntimeException('FAILED: '.json_encode($values)); }
echo "PASS: 15-minute chart handles periods without a usable interval.\n";
