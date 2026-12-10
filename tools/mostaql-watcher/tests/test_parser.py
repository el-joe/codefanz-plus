"""Parser and signing tests against saved Mostaql pages (no browser, no network).

Run from tools/mostaql-watcher:  python3 -I -m unittest discover -s tests -t .
"""

import hashlib
import hmac
import sys
import unittest
from pathlib import Path
from unittest import mock

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))

import mostaql_parser as parser  # noqa: E402
import mostaql_watcher as watcher  # noqa: E402

FIXTURES = HERE / "fixtures"


class BrowserFilterTest(unittest.TestCase):
    def allowed(self, url: str, resource_type: str = "script") -> bool:
        route = mock.Mock()
        route.request.url, route.request.resource_type = url, resource_type
        watcher.BrowserFetcher(None)._route(route)
        return route.continue_.called

    def test_the_waf_challenge_can_load(self) -> None:
        self.assertTrue(self.allowed("https://abc.def.eu-west-1.token.awswaf.com/abc/challenge.js"))
        self.assertTrue(self.allowed("https://abc.def.eu-west-1.token.awswaf.com/abc/mp_verify", "fetch"))

    def test_other_third_parties_stay_blocked(self) -> None:
        self.assertFalse(self.allowed("https://www.googletagmanager.com/gtm.js"))
        self.assertFalse(self.allowed("https://token.awswaf.com.example.net/challenge.js"))

    def test_an_unsolved_waf_challenge_is_reported_as_blocked(self) -> None:
        self.assertTrue(parser.looks_blocked('<html><head><script>window.gokuProps = {};</script></head></html>'))
        self.assertFalse(parser.looks_blocked((FIXTURES / "listing.html").read_text(encoding="utf-8")))


class ListingTest(unittest.TestCase):
    def setUp(self) -> None:
        self.projects = parser.parse_listing((FIXTURES / "listing.html").read_text(encoding="utf-8"))

    def test_every_row_is_parsed(self) -> None:
        self.assertEqual([1296652, 1296634, 1270931], [project["id"] for project in self.projects])

    def test_fields_of_the_first_project(self) -> None:
        first = self.projects[0]
        self.assertEqual("المساعدة في فتح حساب google play وحساب app store", first["title"])
        self.assertTrue(first["url"].startswith("https://mostaql.com/project/1296652-"))
        self.assertEqual("Mohamad C.", first["client_name"])
        self.assertEqual("2026-12-02 14:15:03", first["published_at"])
        self.assertEqual(12, first["bids_count"])
        self.assertIn("غوغل بلاي", first["brief"])

    def test_page_without_rows_gives_nothing(self) -> None:
        self.assertEqual([], parser.parse_listing("<html><body><p>لا توجد مشاريع</p></body></html>"))

    def test_rows_without_a_project_link_are_skipped(self) -> None:
        html = '<table><tr class="project-row"><td><h2><a href="https://mostaql.com/u/x">x</a></h2></td></tr></table>'
        self.assertEqual([], parser.parse_listing(html))

    def test_arabic_indic_bid_counts(self) -> None:
        html = ('<table><tr class="project-row"><td><h2><a href="https://mostaql.com/project/42-x">مشروع</a></h2>'
                '<ul class="project__meta"><li>٧ عروض</li></ul></td></tr></table>')
        self.assertEqual(7, parser.parse_listing(html)[0]["bids_count"])


class DetailTest(unittest.TestCase):
    def setUp(self) -> None:
        self.detail = parser.parse_detail((FIXTURES / "detail.html").read_text(encoding="utf-8"))

    def test_budget_duration_and_type(self) -> None:
        self.assertEqual(100.0, self.detail["budget_min"])
        self.assertEqual(100.0, self.detail["budget_max"])
        self.assertEqual("USD", self.detail["currency"])
        self.assertEqual("2 يومين", self.detail["duration"])
        self.assertEqual("مبلغ ثابت", self.detail["project_type"])

    def test_skills_description_client_and_category(self) -> None:
        self.assertEqual(["تصميم تطبيقات", "برمجة أندرويد", "هندسة البرمجيات", "برمجة iOS", "تطوير البرمجيات"], self.detail["skills"])
        self.assertIn("\n", self.detail["description"])
        self.assertIn("25$ و100$", self.detail["description"])
        self.assertEqual("Mohamad C.", self.detail["client_name"])
        self.assertEqual("برمجة، تطوير المواقع والتطبيقات", self.detail["category"])

    def test_budget_range(self) -> None:
        html = '<div id="project-meta-panel"><span data-type="project-budget_range"><span dir="rtl">$250.00 - $1,500.00</span></span></div>'
        detail = parser.parse_detail(html)
        self.assertEqual((250.0, 1500.0), (detail["budget_min"], detail["budget_max"]))

    def test_missing_markup_degrades_to_empty(self) -> None:
        self.assertEqual({}, parser.parse_detail("<html><body>تغير التصميم</body></html>"))

    def test_challenge_pages_are_detected(self) -> None:
        self.assertTrue(parser.looks_blocked("<html><head><title>Just a moment...</title></head></html>"))
        self.assertFalse(parser.looks_blocked((FIXTURES / "listing.html").read_text(encoding="utf-8")))


class SigningTest(unittest.TestCase):
    def test_signature_matches_the_laravel_scheme(self) -> None:
        body = b'{"projects":[]}'
        expected = "sha256=" + hmac.new(b"secret", b"1700000000." + body, hashlib.sha256).hexdigest()
        self.assertEqual(expected, watcher.sign("secret", 1700000000, body))

    def test_budget_label(self) -> None:
        self.assertEqual("$250 – $500", watcher.budget_label({"budget_min": 250.0, "budget_max": 500.0}))
        self.assertEqual("—", watcher.budget_label({}))


if __name__ == "__main__":
    unittest.main()
