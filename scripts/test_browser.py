#!/usr/bin/env python3
"""Check the built reference in a real browser, straight from disk. Needs `pip install playwright` and its Chromium.

    python scripts/test_browser.py [--axe path/to/axe.min.js]

Build the reference first. With --axe, every theme is also scanned for WCAG 2.2 A and AA problems."""
# SPDX-License-Identifier: AGPL-3.0-or-later
import argparse
import json
import subprocess
from pathlib import Path
import sys
import unittest

from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parents[1]
BOOK = (ROOT / "browser/book").as_uri()
THEMES = ("light", "rust", "coal", "navy", "ayu")
AXE = None


class BrowserChecks(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.playwright = sync_playwright().start()
        cls.chromium = cls.playwright.chromium.launch(headless=True)
        cls.records = {}
        for category in ("aosp", "carrier", "google", "misc", "oem"):
            for item in json.loads((ROOT / f"{category}.json").read_text(encoding="utf-8")):
                cls.records[item["id"]] = {**item, "category": category}

    @classmethod
    def tearDownClass(cls):
        cls.chromium.close()
        cls.playwright.stop()

    def open(self, address="index.html", **options):
        context = self.chromium.new_context(viewport={"width": 1280, "height": 900}, **options)
        self.addCleanup(context.close)
        self.outside, self.problems = [], []
        context.route(lambda url: not url.startswith("file:"), lambda route: (self.outside.append(route.request.url), route.abort()))
        page = context.new_page()
        page.on("console", lambda message: self.problems.append(message.text) if message.type == "error" else None)
        page.on("pageerror", lambda error: self.problems.append(str(error)))
        page.goto(f"{BOOK}/{address}")
        return page

    def results(self, page):
        page.wait_for_function("() => /match/.test(document.querySelector('#mdbook-searchresults-header').textContent)")
        return page.eval_on_selector_all("#mdbook-searchresults li", """rows => rows.map(row => ({
            id: row.querySelector('a').getAttribute('href').split('/').pop().replace('.html', ''),
            tags: [...row.querySelectorAll('.tags span')].map(tag => tag.textContent), text: row.textContent}))""")

    def total(self, page):
        return int(page.inner_text("#mdbook-searchresults-header").split()[0].replace(",", ""))

    def test_any_part_of_a_name_finds_the_package(self):
        page = self.open()
        page.click("#mdbook-search-toggle")
        for term, wanted in {"honeyboard": "com.samsung.android.honeyboard", "securitycenter": "com.miui.securitycenter",
                             "samsungapps": "com.sec.android.app.samsungapps", "smartsuggestions": "com.samsung.android.smartsuggestions",
                             "systemui": "com.android.systemui"}.items():
            with self.subTest(term=term):
                page.fill("#mdbook-searchbar", term)
                self.assertIn(wanted, [row["id"] for row in self.results(page)[:5]])
        for exact in ("com.android.systemui", "com.facebook.appmanager", "package:com.android.phone", "android"):
            with self.subTest(exact=exact):
                page.fill("#mdbook-searchbar", exact)
                wanted = exact.removeprefix("package:")
                if wanted in self.records:
                    self.assertEqual(self.results(page)[0]["id"], wanted)
        self.assertEqual((self.outside, self.problems), ([], []))

    def test_ids_that_differ_only_by_case_open_their_own_pages(self):
        page = self.open()
        page.click("#mdbook-search-toggle")
        lower = {}
        for name in self.records:
            lower.setdefault(name.lower(), []).append(name)
        pairs = [names for names in lower.values() if len(names) > 1]
        self.assertTrue(pairs)
        for name in sum(pairs, []):
            page.fill("#mdbook-searchbar", name)
            self.results(page)
            page.press("#mdbook-searchbar", "Enter")
            page.wait_for_url("**/bloatware/**")
            self.assertEqual(page.inner_text(".package-id"), name)
            page.goto(f"{BOOK}/index.html")
            page.click("#mdbook-search-toggle")

    def test_results_show_and_filter_by_level_and_category(self):
        page = self.open("index.html?search=samsung")
        rows = self.results(page)
        everything = self.total(page)
        self.assertEqual(len(rows), 50)
        self.assertGreater(everything, 50)
        self.assertIn("Showing the first 50.", page.inner_text("#mdbook-searchresults-header"))
        names = page.evaluate("[adl_packages.levels, adl_packages.categories]")
        for row in rows:
            if row["id"] in self.records:
                record = self.records[row["id"]]
                self.assertEqual(row["tags"], [names[0][record["removal"]], names[1][record["category"]]])
        page.click("#adl-more")
        page.wait_for_function("document.querySelectorAll('#mdbook-searchresults li').length === 100")
        page.fill("#mdbook-searchbar", "")
        for level in names[0]:
            page.select_option("#adl-level", level)
            page.wait_for_function("name => document.querySelector('#mdbook-searchresults .tags span')?.textContent === name", arg=names[0][level])
            self.assertEqual(self.total(page), sum(item["removal"] == level for item in self.records.values()))
        page.select_option("#adl-level", "unsafe")
        page.select_option("#adl-category", "google")
        page.wait_for_function("[...document.querySelectorAll('#mdbook-searchresults .tags')].every(tag => tag.textContent === 'Unsafe to removeGoogle')")
        self.assertEqual(self.total(page), sum(item["removal"] == "unsafe" and item["category"] == "google" for item in self.records.values()))
        self.assertIn("level=unsafe&category=google", page.url)
        page.reload()
        self.assertEqual({tuple(row["tags"]) for row in self.results(page)}, {("Unsafe to remove", "Google")})
        self.assertEqual((self.outside, self.problems), ([], []))

    def test_search_text_is_never_treated_as_markup(self):
        page = self.open("index.html?search=%3Cimg%20src%3Dx%20onerror%3Dalert(1)%3E")
        page.wait_for_function("/matches/.test(document.querySelector('#mdbook-searchresults-header').textContent)")
        self.assertEqual(page.locator("#mdbook-search-wrapper img").count(), 0)
        page.fill("#mdbook-searchbar", "a(b[")
        self.assertEqual(self.problems, [])

    def test_pasted_list_is_checked_without_the_network(self):
        page = self.open("check-list.html", offline=True)
        same_case = [name for name in self.records if name.lower() == "com.android.systemui"][0]
        page.fill("#adl-check-input", "\n".join([
            "PS C:\\> adb shell pm list packages -f",
            f"package:{same_case}",
            "package:/data/app/~~a1==/com.facebook.appmanager-b2==/base.apk=com.facebook.appmanager",
            "package:com.samsung.android.honeyboard  installer=com.sec.android.app.samsungapps",
            "package:com.miui.securitycenter uid:1000",
            "com.android.phone",
            "package:com.example.unknown",
            "package:com.android.phone",
        ]))
        page.click("#adl-check button[type=submit]")
        page.wait_for_selector("#adl-check-results h2")
        self.assertEqual(page.inner_text("#adl-check-status"), "6 packages read: 5 in this list and 1 not in this list. 1 piece of text wasn't a package ID.")
        groups = page.evaluate("""Object.fromEntries([...document.querySelectorAll('#adl-check-results h2')].map(h =>
            [h.textContent.replace(/ \\(\\d+\\)$/, ''), [...h.nextElementSibling.nextElementSibling.children].map(li => [li.querySelector('code')?.textContent, li.querySelector('a')?.getAttribute('href') ?? null])]))""")
        levels = page.evaluate("adl_packages.levels")
        for name in (same_case, "com.facebook.appmanager", "com.samsung.android.honeyboard", "com.miui.securitycenter", "com.android.phone"):
            self.assertIn(f"bloatware/{name}.html", [link for _, link in groups[levels[self.records[name]["removal"]]]])
        self.assertEqual(groups["Not in this list"], [["com.example.unknown", None]])
        self.assertEqual((self.outside, self.problems), ([], []))
        self.assertEqual(page.evaluate("Object.keys(localStorage).filter(key => !key.startsWith('mdbook-'))"), [])

    def test_pasted_list_with_several_packages_on_a_line(self):
        page = self.open("check-list.html", offline=True)
        page.fill("#adl-check-input", "\n".join([
            "package:com.android.phone package:com.android.systemui",
            "com.facebook.appmanager com.example.unknown",
            "package:com.miui.securitycenter uid:1000,1001000",
            "error: com.example.other isn't connected",
        ]))
        page.click("#adl-check button[type=submit]")
        page.wait_for_selector("#adl-check-results h2")
        self.assertEqual(page.inner_text("#adl-check-status"), "5 packages read: 4 in this list and 1 not in this list. 1 piece of text wasn't a package ID.")
        shown = page.eval_on_selector_all("#adl-check-results li code", "codes => codes.map(code => code.textContent)")
        self.assertEqual(sorted(shown), ["com.android.phone", "com.android.systemui", "com.example.unknown", "com.facebook.appmanager", "com.miui.securitycenter", "error: com.example.other isn't connected"])
        self.assertEqual((self.outside, self.problems), ([], []))

    def test_every_word_of_a_pasted_list_is_read_or_reported(self):
        page = self.open("check-list.html", offline=True)
        app, phone, unknown = "com.facebook.appmanager", "com.android.phone", "com.example.unknown"
        for text, read, skipped in (
            (f"{app} android {phone}", [app, "android", phone], []),
            (f"{app} com.b-c ({phone}) {unknown}", [app, phone, unknown], ["com.b-c"]),
            (f"/a/b.apk={app} /c/d.apk={phone}", [app, phone], []),
            (f"package:/system/priv-app/My App/My App.apk={unknown}", [unknown], []),
            (f"{phone}\tv1.2.3\tbase.apk\n- '{app}'", [app, phone], ["v1.2.3 base.apk"]),
            (f"package:{phone} versionCode:34 installer=null", [phone], []),
            (f"Please keep {phone}", [], [f"Please keep {phone}"]),
            ("installer=com.android.vending", [], ["installer=com.android.vending"]),
            ("package:com.example.search.apk", ["com.example.search.apk"], []),
            (f"package:{phone} uid:1001,1101001\npackage:{app} uid:10123", [app, phone], []),
            ("uid:10123", [], ["uid:10123"]),
            (f"{phone} com.example.installer=x", [phone], ["com.example.installer=x"]),
            (f"/sdcard {app} /c/d.apk={phone}", [], [f"/sdcard {app} /c/d.apk={phone}"]),
            (f"{app} /sdcard {unknown} /c/d.apk={phone}", [app, unknown, phone], ["/sdcard"]),
            (f"package:/system/apex/com.example.unknown.apex={unknown} versionCode:1", [unknown], []),
            ("nothing here", [], ["nothing here"]),
        ):
            with self.subTest(text):
                page.click("#adl-check button[type=reset]")
                page.fill("#adl-check-input", text)
                page.click("#adl-check button[type=submit]")
                page.wait_for_function("document.querySelector('#adl-check-status').textContent")
                status = page.inner_text("#adl-check-status")
                self.assertTrue(status.startswith(f"{len(read)} package{'s' * (len(read) != 1)} read:" if read else "No package IDs found."), status)
                shown = page.eval_on_selector_all("#adl-check-results li code", "codes => codes.map(code => code.textContent)")
                self.assertEqual(sorted(shown), sorted(read + skipped))
        self.assertEqual((self.outside, self.problems), ([], []))

    def test_single_keys_do_nothing_outside_the_search_box(self):
        page = self.open("bloatware/com.android.systemui.html")
        for key in ("s", "/", "?", "S"):
            page.keyboard.press(key)
        self.assertFalse(page.is_visible("#mdbook-search-wrapper"))
        self.assertTrue(page.url.endswith("bloatware/com.android.systemui.html"))
        page.click("#mdbook-search-toggle")
        page.keyboard.type("s/?")
        self.assertEqual(page.input_value("#mdbook-searchbar"), "s/?")
        page.keyboard.press("Escape")
        self.assertFalse(page.is_visible("#mdbook-search-wrapper"))
        self.assertEqual(page.evaluate("document.activeElement.id"), "mdbook-search-toggle")
        self.assertEqual(self.problems, [])

    def test_arrow_keys_move_through_the_results(self):
        page = self.open("index.html?search=honeyboard")
        self.results(page)
        page.focus("#mdbook-searchbar")
        page.keyboard.press("ArrowDown")
        self.assertIn("honeyboard", page.evaluate("document.activeElement.href"))
        page.keyboard.press("ArrowUp")
        self.assertEqual(page.evaluate("document.activeElement.id"), "mdbook-searchbar")
        page.keyboard.press("ArrowRight")
        self.assertIn("index.html", page.url)

    def test_pages_stay_small_and_load_cleanly(self):
        for address in ("index.html", "bloatware/com.android.systemui.html", "bloatware/com.miui.securitycenter.html", "suggestions/keyboards.html", "check-list.html", "404.html"):
            with self.subTest(address=address):
                page = self.open(address)
                self.assertLess(page.evaluate("document.querySelectorAll('*').length"), 3000)
                self.assertEqual((self.outside, self.problems), ([], []))

    def test_every_package_is_on_its_category_page(self):
        page = self.open()
        found = 0
        for category in ("aosp", "carrier", "google", "misc", "oem"):
            page.goto(f"{BOOK}/categories/{category}.html")
            listed = page.eval_on_selector_all("main li code", "nodes => nodes.map(node => node.textContent)")
            self.assertEqual(sorted(listed), sorted(name for name, item in self.records.items() if item["category"] == category))
            found += len(listed)
        self.assertEqual(found, len(self.records))

    def test_sidebar_marks_where_you_are(self):
        for address, wanted in (("index.html", "Reference overview"), ("bloatware/com.samsung.android.honeyboard.html", "Device makers"),
                                ("suggestions/keyboards.html", "Replacement categories"), ("categories/google.html", "Google")):
            page = self.open(address)
            self.assertEqual(page.eval_on_selector_all("#mdbook-sidebar a.active", "links => links.map(link => link.textContent)"), [wanted])

    def test_keyboard_opens_and_closes_the_contents(self):
        page = self.open("bloatware/com.android.systemui.html")
        page.focus("#mdbook-sidebar-toggle")
        for shown in (False, True):
            page.keyboard.press("Enter")
            page.wait_for_function("shown => (getComputedStyle(document.querySelector('#mdbook-sidebar')).display !== 'none') === shown", arg=shown)
            self.assertEqual(page.get_attribute("#mdbook-sidebar-toggle", "aria-expanded"), str(shown).lower())

    def test_contents_work_without_javascript(self):
        page = self.open("bloatware/com.android.systemui.html", java_script_enabled=False)
        self.assertEqual(page.locator("iframe:not([title])").count(), 0)
        page.click("noscript label")
        self.assertTrue(page.is_visible("#mdbook-sidebar a >> text=Device makers"))
        page.click("#mdbook-sidebar a >> text=Google")
        self.assertIn("categories/google.html", page.url)

    def translated_page(self, outdated):
        """A built page whose notes come from the generator with a Spanish and an Arabic translation."""
        entry = "['name' => '%s', 'direction' => '%s', 'text' => '%s', 'outdated' => " + ("true]" if outdated else "false]")
        code = ("require 'scripts/reference.php'; echo render_text('English notes', ['es' => " + entry % ("Español", "ltr", "Notas")
                + ", 'ar' => " + entry % ("العربية", "rtl", "ملاحظات") + "]);")
        block = subprocess.run(["php", "-r", code], cwd=ROOT, check=True, capture_output=True, encoding="utf-8").stdout.strip()
        folder = ROOT / "browser/book/bloatware"
        source = (folder / "com.android.systemui.html").read_text(encoding="utf-8")
        head, found, rest = source.partition('<h2>Recorded notes</h2>')
        self.assertTrue(found)
        start, end = rest.index('<div class="package-description">'), rest.index("</div>") + len("</div>")
        page = folder / "adl-translated.html"
        page.write_text(head + found + rest[:start] + block + rest[end:], encoding="utf-8")
        self.addCleanup(page.unlink, missing_ok=True)
        return "bloatware/adl-translated.html"

    def test_translation_opens_in_the_readers_language(self):
        read = """() => [...document.querySelectorAll('.translated details')].map(text => [text.lang, text.open])"""
        address = self.translated_page(outdated=False)
        for locale, wanted in {"en-US": [["en", True], ["es", False], ["ar", False]], "ar-EG": [["ar", True], ["en", False], ["es", False]],
                               "es": [["es", True], ["en", False], ["ar", False]], "fr-FR": [["en", True], ["es", False], ["ar", False]]}.items():
            with self.subTest(locale=locale):
                page = self.open(address, locale=locale)
                self.assertEqual(page.evaluate(read), wanted)
                self.assertEqual(self.problems, [])
        page = self.open(address, locale="ar")
        self.assertTrue(page.is_visible("text=ملاحظات"))
        self.assertFalse(page.is_visible("text=English notes"))
        page.click("text=English original")
        self.assertTrue(page.is_visible("text=English notes"))
        page = self.open(address, java_script_enabled=False)
        self.assertTrue(page.is_visible("text=English notes"))

    def test_outdated_translation_keeps_the_english_open(self):
        page = self.open(self.translated_page(outdated=True), locale="ar")
        self.assertEqual(page.evaluate("() => [...document.querySelectorAll('.translated details')].map(text => [text.lang, text.open])"),
                         [["en", True], ["es", False], ["ar", True]])
        self.assertTrue(page.is_visible("text=older than the English text"))

    def test_no_serious_accessibility_problem(self):
        if AXE is None:
            self.skipTest("Pass --axe to scan for accessibility problems")
        translated = self.translated_page(outdated=True)
        for theme in THEMES:
            for address in ("index.html", "bloatware/com.android.systemui.html", "bloatware/com.samsung.android.honeyboard.html",
                            "index.html?search=samsung", "check-list.html", "reading-guide.html", "suggestions/keyboards.html", translated):
                with self.subTest(theme=theme, address=address):
                    page = self.open()
                    page.evaluate("theme => localStorage.setItem('mdbook-theme', theme)", theme)
                    page.goto(f"{BOOK}/{address}")
                    if "search=" in address:
                        self.results(page)
                    if address == "check-list.html":
                        page.fill("#adl-check-input", "com.android.systemui\ncom.example.unknown\ncom.facebook.appmanager")
                        page.click("#adl-check button[type=submit]")
                        page.wait_for_selector("#adl-check-results h2")
                    page.wait_for_timeout(400)
                    page.evaluate(AXE)
                    found = page.evaluate("""axe.run({runOnly: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']}).then(result =>
                        result.violations.map(item => [item.id, item.impact, item.nodes.slice(0, 4).map(node => node.target.join(' '))]))""")
                    self.assertEqual(found, [])


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("--axe", type=Path)
    options, rest = parser.parse_known_args()
    if options.axe:
        AXE = options.axe.read_text(encoding="utf-8")
    if not (ROOT / "browser/book/index.html").is_file():
        sys.exit("Build the reference first: python scripts/build.py")
    unittest.main(argv=[sys.argv[0], *rest], verbosity=2)
