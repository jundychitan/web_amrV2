"""Static coverage contract for active browser downloads; excludes inactive archive names."""
from pathlib import Path
import re
import unittest

from all_report_download_http_test import CASES

ROOT = Path(__file__).resolve().parents[1]


class ReportInventoryTests(unittest.TestCase):
    def setUp(self):
        self.service = (ROOT / "application/libraries/Report_exports.php").read_text()
        self.controller = (ROOT / "application/controllers/Report_action.php").read_text()
        self.specs = re.findall(
            r"'(\w+)' => array\('(\w+)', '(\w+)', '(GET|POST)', '([^']+)'\)", self.service)

    def test_every_kind_has_real_http_format_coverage(self):
        self.assertEqual(len(self.specs), 12)
        self.assertEqual({row[0] for row in self.specs}, {row[0] for row in CASES})
        formats = {row[0]: row[4] for row in CASES}
        for kind, preview, download, method, filename in self.specs:
            self.assertRegex(filename, r"^[A-Za-z0-9_-]+\.(xlsx|csv|txt)$")
            self.assertTrue(filename.endswith("." + formats[kind]))

    def test_all_legacy_actions_are_protected_wrappers(self):
        actions = set()
        for kind, preview, download, method, filename in self.specs:
            for action, direct in ((preview, False), (download, preview != download)):
                actions.add(action)
                pattern = (r"public function " + action + r"\(\)\s*\{"
                           r"\s*\$this->load->library\('report_exports'\);"
                           r"\s*\$this->report_exports->respond\('" + kind + "', "
                           + ("TRUE" if direct else "FALSE") + r"\);\s*\}")
                self.assertRegex(self.controller, pattern)
        exposed = set(re.findall(r"public function (\w+)\(", self.controller))
        exports = {name for name in exposed if name.endswith("_post") or "download" in name
                   or name.endswith("_post_new") or name.startswith("view_offline")}
        self.assertEqual(exports, actions | {"meter_location_report_post", "meter_location_sap_report_download"})

    def test_only_protected_controller_sends_attachments(self):
        found = []
        for path in (ROOT / "application/controllers").glob("*.php"):
            if not re.fullmatch(r"[A-Za-z_]\w*\.php", path.name):
                continue  # invalid controller-class archive names are not routes
            text = path.read_text()
            if "Content-Disposition" in text:
                found.append(path.name)
            if path.name == "Report_action.php":
                self.assertNotIn("readfile(", text)
                self.assertNotIn("/reports/", text)
                self.assertNotIn("php://output", text)
        self.assertEqual(found, ["Report_download.php"])

    def test_renderer_has_only_controlled_export_sinks(self):
        renderer = (ROOT / "application/libraries/Report_renderer.php").read_text()
        self.assertNotIn("php://output", renderer)
        self.assertNotIn("Content-Disposition", renderer)
        self.assertNotRegex(renderer, r"""(?:fopen|readfile)\(["'](?:\./)?reports/""")
        self.assertNotIn("base_url('/reports/'", renderer)
        self.assertIn("$this->artifact->write(", renderer)

    def test_remaining_report_pages_have_safe_error_support(self):
        for name in ("meter_all_logs_report.php", "meter_abp_report.php",
                     "meter_location_sap_report.php", "meter_location_sap_list_report.php"):
            text = (ROOT / "application/views/report" / name).read_text()
            self.assertIn("assets/report_downloads.js", text)

    def test_collection_queries_are_capped_before_materializing(self):
        source = (ROOT / "application/models/Report_model.php").read_text()
        methods = list(re.finditer(r"public function (\w+)\(", source))
        bodies = {match[1]: source[match.start():methods[index + 1].start() if index + 1 < len(methods) else len(source)]
                  for index, match in enumerate(methods)}
        for name in ("meter_all_logs_report", "location_gateway_list", "gateway_meter_list",
                     "offline_meters", "offline_meters_per_gateway", "offline_gateway",
                     "offline_gateway_per_site", "meter_by_physical_location_list",
                     "meter_sap_report_query", "meter_sap_report_query_old_format",
                     "meter_sap_report_query_robinsons", "meter_sap_list_report_query"):
            self.assertIn("LIMIT 5001", bodies[name], name)


if __name__ == "__main__":
    unittest.main()
