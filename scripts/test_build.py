#!/usr/bin/env python3
# SPDX-License-Identifier: AGPL-3.0-or-later
import hashlib
import json
from pathlib import Path
import tempfile
import unittest
import zipfile
from build import CATEGORIES, DATA_FILE, DATA_INFO_FILE, ROOT, check_search_data, load_json, release_data, safe_clean, validate_links, write_archive, write_checksums

INFO = {"date": "2026-01-31", "packages": 5000, "suggestion_lists": 40}


class BuildChecks(unittest.TestCase):
    def test_json_is_utf8_independent_of_system_locale(self):
        with tempfile.TemporaryDirectory() as temp:
            file = Path(temp) / "data.json"
            file.write_text('{"label": "Андроид 日本語"}', encoding="utf-8")
            self.assertEqual(load_json(file)["label"], "Андроид 日本語")

    def test_same_inputs_produce_same_archive(self):
        with tempfile.TemporaryDirectory() as temp:
            a, b = Path(temp) / "a.zip", Path(temp) / "b.zip"
            files = {"reference/index.html": b"<h1>Example</h1>", "LICENSE": b"Example license"}
            write_archive(a, files, "0.1.0", INFO)
            write_archive(b, files, "0.1.0", INFO)
            self.assertEqual(a.read_bytes(), b.read_bytes())

    def test_manifest_and_crc_match_every_file(self):
        with tempfile.TemporaryDirectory() as temp:
            output = Path(temp) / "result.zip"
            files = {"reference/index.html": b"<h1>Example</h1>", "LICENSE": b"Example license"}
            write_archive(output, files, "0.1.0", INFO)
            with zipfile.ZipFile(output) as archive:
                self.assertIsNone(archive.testzip())
                manifest = json.loads(archive.read("manifest.json"))
                self.assertEqual((manifest["dataset_snapshot"], manifest["packages"], manifest["suggestion_lists"]), ("2026-01-31", 5000, 40))
                self.assertEqual([item["path"] for item in manifest["files"]], sorted(files))
                for item in manifest["files"]:
                    content = archive.read(item["path"])
                    self.assertEqual(item["bytes"], len(content))
                    self.assertEqual(item["sha256"], hashlib.sha256(content).hexdigest())

    def test_existing_archive_is_not_overwritten(self):
        with tempfile.TemporaryDirectory() as temp:
            output = Path(temp) / "result.zip"
            output.write_bytes(b"Keep this file")
            with self.assertRaises(FileExistsError):
                write_archive(output, {}, "0.1.0", INFO)
            self.assertEqual(output.read_bytes(), b"Keep this file")

    def test_archive_traversal_rejected(self):
        for name in ("../escape", "/absolute", "a/../../escape", "a\\escape"):
            with self.subTest(name=name), tempfile.TemporaryDirectory() as temp:
                with self.assertRaises(ValueError):
                    write_archive(Path(temp) / "result.zip", {name: b"example"}, "0.1.0", INFO)

    def test_local_links_include_license_and_anchor_targets(self):
        files = {"reference/index.html": b'<a href="record.html#notes">Read</a><a href="../LICENSE">License</a>',
                 "reference/record.html": b'<h2 id="notes">Notes</h2><a href="https://example.org">External</a>',
                 "LICENSE": b"Example"}
        self.assertEqual(validate_links(files), 2)

    def test_link_to_a_missing_section_fails(self):
        page = b'<h2 id="here">Here</h2><a href="#here">Here</a>'
        self.assertEqual(validate_links({"reference/index.html": page, "reference/other.html": b'<a href="index.html#here">Here</a>'}), 2)
        for files in ({"reference/index.html": page + b'<a href="#gone">Gone</a>'},
                      {"reference/index.html": page, "reference/other.html": b'<a href="index.html#gone">Gone</a>'}):
            with self.assertRaisesRegex(ValueError, "Broken local link in .*#gone"):
                validate_links(files)

    def test_search_data_opens_pages_that_exist(self):
        def files(packages, pages):
            data = json.dumps({"packages": packages, "pages": pages})
            return {"reference/packages.js": f"window.adl_packages = {data};\n".encode(), "reference/guide.html": b'<h2 id="undo">Undo</h2>',
                    "reference/bloatware/a.b.html": b"", "reference/bloatware/a.B--1.html": b""}
        rows = [["a.b", "", "caution", "oem", "Notes"], ["a.B", "", "caution", "oem", "Notes", "a.B--1"]]
        self.assertEqual(validate_links(files(rows, [["Undo", "guide.html#undo", ""]])), 3)
        for packages, pages in (([["a.c", "", "caution", "oem", ""]], []), ([["a.B", "", "caution", "oem", ""]], []), ([], [["Gone", "guide.html#gone", ""]])):
            with self.assertRaisesRegex(ValueError, "Broken local link in reference/packages.js"):
                validate_links(files(packages, pages))
        with self.assertRaisesRegex(ValueError, "can't be read"):
            validate_links({"reference/packages.js": b"window.adl_packages = "})

    def test_search_data_holds_exactly_the_listed_packages(self):
        def content(*ids):
            return f"window.adl_packages = {json.dumps({'packages': [[name, '', 'caution', 'oem', ''] for name in ids], 'pages': []})};\n".encode()
        check_search_data(content("a.b", "a.B"), ["a.B", "a.b"])
        for found, wrong in ((("a.b", "a.c"), "a.B, a.c"), (("a.b", "a.b"), "a.B, a.b"), (("a.b",), "a.B")):
            with self.assertRaisesRegex(ValueError, f"don't match: {wrong}$"):
                check_search_data(content(*found), ["a.b", "a.B"])

    def test_checksums_cover_every_release_file(self):
        with tempfile.TemporaryDirectory() as temp:
            contents = {"offline.zip": b"zip", **release_data(ROOT, "0.1.0", "2026-01-31")}
            for name, content in contents.items():
                (Path(temp) / name).write_bytes(content)
            write_checksums(Path(temp))
            lines = (Path(temp) / "SHA256SUMS.txt").read_bytes().decode().splitlines()
            self.assertEqual(sorted(lines), sorted(f"{hashlib.sha256(content).hexdigest()}  {name}" for name, content in contents.items()))

    def test_broken_local_link_fails(self):
        with self.assertRaisesRegex(ValueError, "Broken local link"):
            validate_links({"reference/index.html": b'<img src="missing.png">'})

    def test_relative_directory_link_resolves_to_index(self):
        files = {"reference/404.html": b'<a href="./">Home</a>', "reference/index.html": b"Example"}
        self.assertEqual(validate_links(files), 1)

    def test_clean_is_limited_to_named_generated_trees(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp).resolve()
            protected = root / "source"
            protected.mkdir()
            marker = protected / "keep.txt"
            marker.write_text("keep")
            with self.assertRaises(ValueError):
                safe_clean(protected, root)
            self.assertTrue(marker.exists())
            build = root / "dist"
            build.mkdir()
            (build / "old.zip").write_bytes(b"generated")
            safe_clean(build, root)
            self.assertFalse(build.exists())

    def test_parent_traversal_cannot_be_a_clean_target(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp).resolve()
            with self.assertRaises(ValueError):
                safe_clean(root / "dist/../source", root)

    def test_merged_data_holds_every_record_unchanged(self):
        merged = json.loads(release_data(ROOT, "0.1.0", "2026-01-31")[DATA_FILE])
        expected = []
        for category in CATEGORIES:
            records = load_json(ROOT / f"{category}.json")
            # Other tools read the root files as plain arrays, so their shape can't change.
            self.assertIsInstance(records, list)
            expected += [(category, record) for record in records]
        actual = [(record["category"], {key: value for key, value in record.items() if key != "category"})
                  for record in merged["packages"]]
        self.assertEqual(actual, expected)
        lists = {file.stem: load_json(file) for file in (ROOT / "suggestions").glob("*.json")}
        self.assertEqual(merged["suggestions"], lists)
        self.assertEqual(merged["translations"], {file.stem: load_json(file) for file in (ROOT / "translations").glob("*.json")})

    def test_descriptor_matches_the_merged_file(self):
        files = release_data(ROOT, "0.1.0", "2026-01-31")
        info, data = json.loads(files[DATA_INFO_FILE]), json.loads(files[DATA_FILE])
        self.assertEqual(info["file"], {"name": DATA_FILE, "bytes": len(files[DATA_FILE]),
                                        "sha256": hashlib.sha256(files[DATA_FILE]).hexdigest()})
        self.assertEqual((info["version"], info["date"]), ("0.1.0", "2026-01-31"))
        self.assertEqual(info["packages"], len(data["packages"]))
        self.assertIsInstance(info["schema_version"], int)
        for key in ("version", "date", "schema_version", "license", "sources"):
            self.assertEqual(info[key], data[key])
        self.assertTrue(all(source["name"] and source["url"] and source["license"] for source in info["sources"]))
        self.assertEqual(files, release_data(ROOT, "0.1.0", "2026-01-31"))

    def test_merged_data_rejects_a_clashing_field(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            for category in CATEGORIES:
                (root / f"{category}.json").write_text("[]", encoding="utf-8")
            (root / "oem.json").write_text('[{"id": "com.example", "category": "own"}]', encoding="utf-8")
            with self.assertRaisesRegex(ValueError, "com.example already has a category"):
                release_data(root, "0.1.0", "2026-01-31")


if __name__ == "__main__":
    unittest.main(verbosity=2)
