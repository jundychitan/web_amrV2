"""All active browser report kinds through real CI routing; disposable fixtures only."""
import argparse
from contextlib import closing
import csv
import http.cookiejar
import io
import json
from pathlib import Path
import re
import socket
import sqlite3
import subprocess
import tempfile
import time
import urllib.parse
import urllib.request
import zipfile

import report_download_http_test as fixture

METER = {"location_id": "SITE", "meter_name": "000123",
         "date_log": "2026-11-01 00:00:00 - 2026-11-02 00:00:00"}
SAP = {"meter_name": "SITE", "meter_role": "Client Meter",
       "date_start": "2026-11-01", "building_list": "All"}
CASES = [
    ("raw", "meter_logs_post", "POST", METER, "xlsx"),
    ("fifteen", "meter_fifteen_report_post", "POST", METER, "xlsx"),
    ("hourly_demand", "meter_hourly_demand_report_post", "POST", METER, "xlsx"),
    ("hourly", "meter_hourly_consumption_report_post", "POST", METER, "xlsx"),
    ("daily", "meter_daily_report_post", "POST", METER, "xlsx"),
    ("sap_legacy", "meter_location_sap_report_post", "GET", SAP, "txt"),
    ("sap", "meter_location_sap_report_post_new", "GET", SAP, "csv"),
    ("master", "meter_location_sap_list_report_post", "GET", {"business_entity": "SITE"}, "xlsx"),
    ("abp", "meter_abp_report_post", "GET", {"business_entity": "SITE"}, "xlsx"),
    ("meters", "meter_list_per_location_report_post", "GET", {"business_entity": "SITE"}, "xlsx"),
    ("offline_meters", "view_offline_meters", "POST", {"site_id": "1", "rtu_id": "42"}, "xlsx"),
    ("offline_gateways", "view_offline_gateway", "POST", {"site_id": "1"}, "xlsx"),
]


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, request, fp, code, message, headers, new_url):
        return None


def call(client, base, action, method, parameters, expected=200):
    path = "/index.php/report_action/" + action
    encoded = urllib.parse.urlencode(parameters).encode()
    if method == "GET":
        path += "?" + encoded.decode()
        encoded = None
    return fixture.request(client, base, path, expected, method, encoded)


RAW_COLUMNS = b"""# Datetime vrms_a vrms_b vrms_c vab vbc vca irms_a irms_b irms_c freq pf kw kva kvar
kwh_del kwh_rec kwh_net kwh_total mac_address""".split()


def link(html):
    return re.search(rb"/index\.php/report_download/index/[a-f0-9]{64}", html)[0].decode()


def check_file(body, headers, extension):
    assert "no-store" in headers["Cache-Control"] and headers["X-Content-Type-Options"] == "nosniff"
    assert int(headers["Content-Length"]) == len(body)
    assert "attachment;" in headers["Content-Disposition"]
    assert headers["Content-Disposition"].endswith("." + extension + '"')
    if extension == "xlsx":
        with zipfile.ZipFile(io.BytesIO(body)) as book:
            assert book.testzip() is None
            assert b"<f>2+2</f>" not in b"".join(book.read(name) for name in book.namelist() if name.startswith("xl/worksheets/sheet"))
    elif extension == "csv":
        rows = list(csv.reader(io.StringIO(body.decode())))
        assert len(rows) >= 2 and body.endswith(b"\r\n")
        assert any('Client, "Name"' in cell for cell in rows[1])
        assert any(cell == "'=2+2" for row in rows for cell in row) or len(rows[0]) == 13
    else:
        assert body.endswith(b"\r\n") and len(body.splitlines()) == 1


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--php", default="php")
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix="amr_all_exports_") as directory:
        temp = Path(directory)
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            port = sock.getsockname()[1]
        fixture.prepare(temp, port)
        # Diagnostics affect only the disposable copied files, not production code.
        for name in ("libraries/Report_exports.php", "controllers/Report_download.php"):
            path = temp / "application" / name
            source = path.read_text()
            source = source.replace(
                "log_message('error', 'Protected report",
                "error_log((string) $error); log_message('error', 'Protected report")
            path.write_text(source)
        base = f"http://127.0.0.1:{port}"
        with (temp / "server.log").open("w+", encoding="utf-8") as log:
            process = subprocess.Popen(
                [args.php, "-d", "error_reporting=32767", "-d", "display_errors=0",
                 "-S", f"127.0.0.1:{port}", "-t", str(temp / "public"), str(temp / "public/router.php")],
                cwd=temp, stdout=log, stderr=log)
            try:
                for _ in range(100):
                    try:
                        fixture.request(fixture.client(), base, "/index.php/fixture/ping")
                        break
                    except OSError:
                        time.sleep(0.1)
                owner, stranger = fixture.client(), fixture.client()
                fixture.request(owner, base, "/index.php/fixture/login/1")
                fixture.request(stranger, base, "/index.php/fixture/login/3")
                fixture.request(owner, base, "/index.php/report_renderer/meter_logs_post", 404)
                for action, parameters in (
                    ("select_location_meter_list", {"location_id": "SITE"}),
                    ("get_building_list", {"location_id": "SITE"}),
                    ("distinct_meter_physical_location", {"business_entity": "SITE"}),
                ):
                    call(fixture.client(), base, action, "POST", parameters, 401)
                    call(stranger, base, action, "POST", parameters, 403)
                    html, _ = call(owner, base, action, "POST", parameters)
                    assert b"<script>" not in html
                for kind, action, method, parameters, extension in CASES:
                    call(fixture.client(), base, action, method, parameters, 401)
                    call(stranger, base, action, method, parameters, 403)
                    html, _ = call(owner, base, action, method, parameters)
                    assert b"/reports/" not in html and b"<script" not in html and b"onerror=" not in html
                    token_link = link(html)
                    fixture.request(stranger, base, token_link, 404)
                    body, headers = fixture.request(owner, base, token_link)
                    check_file(body, headers, extension)
                    stats = json.loads(fixture.request(owner, base, "/index.php/fixture/stats")[0])
                    assert stats["temporary_exports"] == 0
                    print("PASS report kind:", kind, flush=True)
                # Robinsons has a distinct legacy SAP CSV layout and query.
                html, _ = call(owner, base, "meter_location_sap_report_post_new", "GET", dict(SAP, meter_name="ROBINSONS"))
                body, headers = fixture.request(owner, base, link(html))
                check_file(body, headers, "csv")
                # Existing direct URLs authorize first, then redirect to protected requests.
                direct = urllib.request.build_opener(NoRedirect(), urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                fixture.request(direct, base, "/index.php/fixture/login/1")
                for action, parameters in (
                    ("meter_abp_report_download", {"meter_name": "SITE"}),
                    ("meter_list_per_location_report_download", {"business_entity": "SITE"}),
                    ("download_offline_meters", {"site_id": "1", "rtu_id": "42"}),
                    ("download_offline_gateway", {"site_id": "0"}),
                ):
                    call(fixture.client(), base, action, "GET", parameters, 401)
                    _, headers = call(direct, base, action, "GET", parameters, 303)
                    target = urllib.parse.urlsplit(headers["Location"]).path
                    check_file(*fixture.request(direct, base, target), "xlsx")
                with closing(sqlite3.connect(temp / "fixture.sqlite")) as db:
                    db.execute("UPDATE user_tb SET user_access='All' WHERE id=3")
                    db.commit()
                global_html, _ = call(stranger, base, "view_offline_gateway", "POST", {"site_id": "0"})
                with closing(sqlite3.connect(temp / "fixture.sqlite")) as db:
                    db.execute("UPDATE user_tb SET user_access='Selected' WHERE id=3")
                    db.commit()
                fixture.request(stranger, base, link(global_html), 403)
                selected = fixture.client()
                fixture.request(selected, base, "/index.php/fixture/login/2")
                call(selected, base, "view_offline_gateway", "POST", {"site_id": "0"}, 403)
                call(selected, base, "view_offline_meters", "POST", {"site_id": "1", "rtu_id": "43"}, 403)
                own_html, _ = call(selected, base, "meter_logs_post", "POST", METER)
                assert re.findall(rb"<th[^>]*>([^<]*)</th>", own_html) == RAW_COLUMNS, "raw data columns"
                cells = re.findall(rb"<td[^>]*>([^<]*)</td>", own_html)
                assert cells[2:8] == [b"231", b"232", b"233", b"401", b"402", b"403"], cells
                assert len(cells) == len(RAW_COLUMNS)
                with zipfile.ZipFile(io.BytesIO(fixture.request(selected, base, link(own_html))[0])) as book:
                    xml = book.read("xl/worksheets/sheet1.xml")
                    for cell, value in zip(b"CDEFGH", (231, 232, 233, 401, 402, 403)):
                        assert re.search(b'<c r="%c8"[^>]*><v>%d</v>' % (cell, value), xml), "raw data workbook"
                    assert b'r="T7"' in xml and b'r="U7"' not in xml
                fixture.request(selected, base, "/index.php/fixture/revoke")
                fixture.request(selected, base, link(own_html), 403)
                client = fixture.client()
                fixture.request(client, base, "/index.php/fixture/login/4")
                client_html, _ = call(client, base, "meter_logs_post", "POST", METER)
                check_file(*fixture.request(client, base, link(client_html)), "xlsx")
                call(client, base, "meter_logs_post", "POST", dict(METER, location_id="OTHER"), 403)
                call(client, base, "meter_location_sap_list_report_post", "GET", {"business_entity": "SITE"}, 403)
                call(client, base, "view_offline_gateway", "POST", {"site_id": "0"}, 403)
                with closing(sqlite3.connect(temp / "fixture.sqlite")) as db:
                    db.execute("DELETE FROM user_client_meter_access WHERE user_id=4")
                    db.commit()
                fixture.request(client, base, link(client_html), 403)
                fixture.request(owner, base, "/index.php/fixture/expire")
                fixture.request(owner, base, token_link, 404)
                call(owner, base, "meter_logs_post", "POST", dict(METER, file_name="../../etc/passwd"), 400)
                call(owner, base, "meter_fifteen_report_post", "POST",
                     dict(METER, date_log="2024-01-01 - 2026-01-01"), 422)
                call(owner, base, "meter_location_sap_report_download", "GET", {"file_name": "../../etc/passwd"}, 403)
                print("PASS: all report HTTP formats, direct-route protection, client/site/global scope and cleanup.")
            except BaseException:
                log.flush()
                print((temp / "server.log").read_text(errors="replace")[-7000:])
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
