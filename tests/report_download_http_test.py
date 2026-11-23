"""Real CodeIgniter HTTP/session/download tests; synthetic SQLite and localhost only."""
import argparse
from contextlib import closing
import http.cookiejar
import io
import json
from pathlib import Path
import re
import shutil
import socket
import sqlite3
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request
import zipfile

ROOT = Path(__file__).resolve().parents[1]
FIXTURE_MODEL = r"""<?php
class Report_model extends CI_Model {
    public function meter_location_report_query_procedure_limit($site, $from, $to, $role, $sap, $building) {
        if ($this->db->query("SELECT fail FROM fixture_flags")->row_array()['fail']) {
            throw new RuntimeException('Private database details must never appear in HTTP');
        }
        return $this->db->query(
            'SELECT * FROM fixture_rows WHERE meter_site_name = ? AND (? = ? OR building = ?)',
            array($site, $building, 'All', $building))->result_array();
    }
}
"""
FIXTURE_CONTROLLER = r"""<?php
class Fixture extends CI_Controller {
    public function ping() { $this->output->set_output('ready'); }
    public function login($id = '1') {
        $row = $this->db->query('SELECT id, user_type FROM user_tb WHERE id = ?', array($id))->row_array();
        $this->session->sess_regenerate(TRUE);
        $this->session->set_userdata(array('user_id' => (int) $row['id'],
            'currently_logged_in_as' => $row['user_type']));
        $this->output->set_output('synthetic login');
    }
    public function expire() {
        foreach (array('location_report_downloads', 'protected_report_requests') as $key) {
            $records = $this->session->userdata($key);
            if (!is_array($records)) { continue; }
            foreach ($records as &$record) { $record['expires'] = 0; }
            unset($record);
            $this->session->set_userdata($key, $records);
        }
    }
    public function revoke() { $this->db->query("DELETE FROM meter_site_user WHERE user_id = '2'"); }
    public function fail($value = '1') { $this->db->query('UPDATE fixture_flags SET fail = ?', array($value)); }
    public function empty_rows() { $this->db->query('DELETE FROM fixture_rows'); }
    public function stats() {
        $this->output->set_content_type('application/json')->set_output(json_encode(array(
            'temporary_exports' => count(glob(TEST_PRIVATE.'/amr-location-*')) + count(glob(TEST_PRIVATE.'/amr-export-*')),
            'request_count' => count($this->session->userdata('location_report_downloads') ?: array())
        )));
    }
}
"""


def write(path, content):
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(content, encoding="utf-8")


def prepare(temp, port):
    app = temp / "application"
    public = temp / "public"
    for folder in (public, temp / "sessions", temp / "exports", app / "logs", app / "cache"):
        folder.mkdir(parents=True)
    config = (ROOT / "application/config/config.php").read_text()
    config += "\n" + "\n".join(
        "$config[" + json.dumps(key) + "] = " + value + ";"
        for key, value in {
            "base_url": json.dumps(f"http://127.0.0.1:{port}/"),
            "index_page": "'index.php'", "enable_hooks": "FALSE", "composer_autoload": "FALSE",
            "log_threshold": "0", "cookie_secure": "FALSE", "cookie_path": "'/'",
            "sess_cookie_name": "'protected_report_fixture'",
            "sess_save_path": json.dumps(str(temp / "sessions").replace("\\", "/")),
            "csrf_protection": "FALSE", "cookie_domain": "''",
        }.items()
    )
    write(app / "config/config.php", config)
    write(app / "config/autoload.php", """<?php
$autoload = array('packages'=>array(), 'libraries'=>array('database','session'), 'drivers'=>array(),
 'helper'=>array('url'), 'config'=>array(), 'language'=>array(), 'model'=>array());
""")
    write(app / "config/routes.php", "<?php $route['default_controller']='fixture/ping';\n")
    write(app / "config/location_report.php", "<?php $config=array('temporary_root'=>TEST_PRIVATE);\n")
    write(app / "config/report_exports.php", "<?php $config=array('temporary_root'=>TEST_PRIVATE);\n")
    write(app / "config/database.php", "<?php $active_group='default'; $query_builder=TRUE; "
          "$db['default']=array('dbdriver'=>'sqlite3','database'=>" +
          json.dumps(str(temp / "fixture.sqlite").replace("\\", "/")) +
          ",'db_debug'=>FALSE,'pconnect'=>FALSE,'save_queries'=>TRUE);\n")
    for relative in ("controllers/Report_action.php", "controllers/Report_download.php",
                     "models/Report_download_model.php", "libraries/Location_report.php",
                     "libraries/Report_exports.php", "libraries/Report_requests.php", "libraries/Report_artifact.php",
                     "libraries/Report_data.php", "libraries/Report_renderer.php"):
        destination = app / relative
        destination.parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(ROOT / "application" / relative, destination)
    renderer = (ROOT / "application/libraries/Report_renderer.php").read_text()
    columns = sorted(set(re.findall(r"\[['\"]([a-zA-Z_][a-zA-Z_0-9]*)['\"]\]", renderer)))
    write(app / "models/Report_model.php",
          "<?php $GLOBALS['fixture_report_columns']=" + "json_decode(" + json.dumps(json.dumps(columns)) + ",TRUE); "
          "require_once " + json.dumps(str(ROOT / "tests/report_export_fixture.php").replace("\\", "/")) +
          "; class Report_model extends Report_export_fixture {}")
    write(app / "controllers/Fixture.php", FIXTURE_CONTROLLER)
    write(app / "third_party/PHPExcel/PHPExcel.php",
          "<?php require_once " + json.dumps(str(ROOT / "application/third_party/PHPExcel/PHPExcel.php").replace("\\", "/")) + ";")
    front = """<?php
error_reporting(E_ALL);
set_error_handler(function($level,$message,$file,$line) { throw new ErrorException($message,0,$level,$file,$line); });
date_default_timezone_set('Asia/Manila');
define('ENVIRONMENT','testing');
define('BASEPATH',ROOT_PATH.'/system/');
define('APPPATH',TEST_ROOT.'/application/');
define('VIEWPATH',ROOT_PATH.'/application/views/');
define('FCPATH',__DIR__.'/');
define('SELF','index.php');
define('SYSDIR','system');
define('TEST_PRIVATE',TEST_ROOT.'/exports');
require BASEPATH.'core/CodeIgniter.php';
"""
    front = front.replace("ROOT_PATH", json.dumps(str(ROOT).replace("\\", "/")))
    front = front.replace("TEST_ROOT", json.dumps(str(temp).replace("\\", "/")))
    write(public / "index.php", front)
    write(public / "router.php", """<?php
if (strpos(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/reports/') === 0) {
    http_response_code(403); return;
}
$_SERVER['SCRIPT_NAME']='/index.php';
$_SERVER['PHP_SELF']='/index.php';
require __DIR__.'/index.php';
""")
    with closing(sqlite3.connect(temp / "fixture.sqlite")) as db:
        db.executescript("""
CREATE TABLE user_tb (id INTEGER, user_type TEXT, user_access TEXT);
INSERT INTO user_tb VALUES (1,'Admin','Selected'),(2,'BA','Selected'),(3,'BA','Selected'),(4,'Client','All');
CREATE TABLE meter_site (id INTEGER, site_code TEXT, site_name TEXT, business_entity TEXT);
INSERT INTO meter_site VALUES (1,'SITE','<b>Site Name</b>','Business'),(2,'OTHER','Other','Business');
INSERT INTO meter_site VALUES (3,'ROBINSONS','Robinsons','ROBINSONS');
CREATE TABLE meter_site_user (user_id TEXT, meter_site_id INTEGER);
INSERT INTO meter_site_user VALUES ('2',1);
CREATE TABLE meter_details (id INTEGER, meter_name TEXT, meter_site_id INTEGER, meter_site_name TEXT);
INSERT INTO meter_details VALUES (10,'000123',1,'SITE'),(20,'000123',2,'OTHER'),(30,'000123',3,'ROBINSONS');
CREATE TABLE meter_rtu (id INTEGER, rtu_site_id INTEGER);
INSERT INTO meter_rtu VALUES (42,1),(43,3);
CREATE TABLE user_client_meter_access (user_id INTEGER, meter_id INTEGER);
INSERT INTO user_client_meter_access VALUES (4,10);
CREATE TABLE fixture_flags (fail INTEGER);
INSERT INTO fixture_flags VALUES (0);
CREATE TABLE fixture_rows (
 meter_site_name TEXT, measuring_point TEXT, customer_name TEXT, meter_name TEXT,
 rtu_sn_number TEXT, building TEXT, physical_location TEXT, min_wh_total REAL,
 max_wh_total REAL, meter_multiplier REAL, date_start TEXT, date_end TEXT);
INSERT INTO fixture_rows VALUES
 ('SITE','=2+2','<script>{elapsed_time}</script>','000123','GW','B1','Floor',1000.25,2500.75,2,
  '2026-11-01 00:00:00','2026-11-23 00:00:00');
""")
        db.commit()


def client():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))


def request(opener, base, path, expected=200, method="GET", data=None):
    try:
        response = opener.open(urllib.request.Request(base + path, method=method, data=data), timeout=20)
    except urllib.error.HTTPError as error:
        response = error
    with response:
        body, headers, code = response.read(), response.headers, response.status
    assert code == expected, (path, code, expected, body[:500])
    return body, headers


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--php", default="php")
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix="amr_report_http_") as directory:
        temp = Path(directory)
        with socket.socket() as bound:
            bound.bind(("127.0.0.1", 0))
            port = bound.getsockname()[1]
        prepare(temp, port)
        base = f"http://127.0.0.1:{port}"
        preview = "/index.php/report_action/meter_location_report_post?" + urllib.parse.urlencode({
            "meter_name": "SITE", "date_log": "2026-11-01 - 2026-11-23",
            "meter_role": "Client Meter", "sap_info": "No", "building_list": "All",
        })
        with (temp / "server.log").open("w+", encoding="utf-8") as log:
            process = subprocess.Popen(
                [args.php, "-d", "error_reporting=32767", "-d", "display_errors=0",
                 "-S", f"127.0.0.1:{port}", "-t", str(temp / "public"), str(temp / "public/router.php")],
                cwd=temp, stdout=log, stderr=log)
            try:
                for _ in range(100):
                    try:
                        request(client(), base, "/index.php/fixture/ping")
                        break
                    except (OSError, AssertionError):
                        if process.poll() is not None:
                            break
                        time.sleep(0.1)
                else:
                    raise AssertionError("Fixture HTTP startup timed out")
                owner, selected, stranger, same_user = client(), client(), client(), client()
                request(stranger, base, preview, 401)
                request(stranger, base, "/index.php/report_download/index/" + "a" * 64, 401)
                request(owner, base, "/index.php/fixture/login/1")
                html, headers = request(owner, base, preview)
                assert b"&lt;script&gt;{elapsed_time}&lt;/script&gt;" in html
                assert b"/reports/" not in html and "no-store" in headers["Cache-Control"]
                match = re.search(rb'href="http://127\.0\.0\.1:\d+(/index\.php/report_download/index/[a-f0-9]{64})"', html)
                assert match, html
                download = match[1].decode()
                request(stranger, base, "/index.php/fixture/login/3")
                request(stranger, base, download, 404)
                request(same_user, base, "/index.php/fixture/login/1")
                request(same_user, base, download, 404)
                independent_html = request(same_user, base, preview)[0]
                independent_link = re.search(
                    rb"/index\.php/report_download/index/[a-f0-9]{64}", independent_html)[0].decode()
                assert independent_link != download
                request(same_user, base, independent_link)
                request(owner, base, "/index.php/report_download/_output", 404)
                request(owner, base, "/index.php/report_download/error", 404)
                request(owner, base,
                        "/index.php/report_action/meter_location_sap_report_download?file_name=../../etc/passwd", 403)
                request(owner, base, download + "?file_name=../../etc/passwd", 400)
                request(owner, base, "/index.php/report_download/index/../../etc/passwd", 404)
                request(owner, base, download, 405, "POST")
                body, headers = request(owner, base, download)
                assert headers["Content-Type"].startswith("application/vnd.openxmlformats")
                assert headers["Content-Disposition"] == 'attachment; filename="Location-report.xlsx"'
                assert headers["X-Content-Type-Options"] == "nosniff" and "no-store" in headers["Cache-Control"]
                assert int(headers["Content-Length"]) == len(body)
                with zipfile.ZipFile(io.BytesIO(body)) as book:
                    assert b"000123" in book.read("xl/sharedStrings.xml")
                    assert b"{elapsed_time}" in book.read("xl/sharedStrings.xml")
                    assert b"3001" in book.read("xl/worksheets/sheet1.xml")
                    assert b"<f>" not in book.read("xl/worksheets/sheet1.xml")
                stats = json.loads(request(owner, base, "/index.php/fixture/stats")[0])
                assert stats["temporary_exports"] == 0
                request(owner, base, download)  # Safe repeat download, still within expiry.
                request(owner, base, "/index.php/fixture/expire")
                request(owner, base, download, 404)
                request(selected, base, "/index.php/fixture/login/2")
                selected_html = request(selected, base, preview)[0]
                selected_link = re.search(rb"/index\.php/report_download/index/[a-f0-9]{64}", selected_html)[0].decode()
                request(selected, base, "/index.php/fixture/revoke")
                request(selected, base, selected_link, 403)
                request(selected, base, preview, 403)
                request(stranger, base, "/index.php/fixture/login/4")
                request(stranger, base, preview, 403)
                bad_dates = preview.replace("2026-11-01", "2026-02-30")
                request(owner, base, bad_dates, 400)
                request(owner, base, preview + "&meter_name[]=SITE", 400)
                request(owner, base, "/index.php/fixture/fail/1")
                error = request(owner, base, preview, 503)[0]
                assert b"Private database details" not in error
                request(owner, base, "/index.php/fixture/fail/0")
                request(owner, base, "/index.php/fixture/empty_rows")
                empty = request(owner, base, preview)[0]
                assert b"No Result Found" in empty and b"DOWNLOAD" not in empty
                assert json.loads(request(owner, base, "/index.php/fixture/stats")[0])["temporary_exports"] == 0
                print("PASS: protected Location preview/download HTTP, actual CI sessions, revocation, XLSX headers and cleanup.")
            except BaseException:
                log.flush()
                print((temp / "server.log").read_text(encoding="utf-8", errors="replace")[-5000:])
                raise
            finally:
                process.terminate()
                try:
                    process.wait(timeout=5)
                except subprocess.TimeoutExpired:
                    process.kill()
                    process.wait(timeout=5)


if __name__ == "__main__":
    main()
