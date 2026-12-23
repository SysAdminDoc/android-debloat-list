#!/usr/bin/env python3
# SPDX-License-Identifier: AGPL-3.0-or-later
import contextlib
import io
import json
from pathlib import Path
import sys
import tempfile
import unittest
from unittest import mock
import compare_uad
from compare_uad import compare, render, summarize


def entry(level, description="Notes"):
    return {"list": "Oem", "description": description, "removal": level}


class CompareChecks(unittest.TestCase):
    def setUp(self):
        self.baseline = summarize({"a.same": entry("Recommended"), "b.level": entry("Recommended"),
                                   "c.text": entry("Expert", "Old text"), "d.gone": entry("Unsafe")})
        self.uad = {"a.same": entry("Recommended", "Notes\n"), "b.level": entry("Unsafe"),
                    "c.text": entry("Expert", "Causes a boot loop"), "e.new": entry("Advanced")}

    def test_every_kind_of_change_is_listed_once(self):
        rows = compare(self.baseline, self.uad, {"a.same": "delete", "b.level": "delete"})
        self.assertEqual(rows["levels"], [("b.level", "delete", "unsafe", "delete")])
        self.assertEqual(rows["descriptions"], [("c.text", "Causes a boot loop")])
        self.assertEqual(rows["added"], [("e.new", "replace", None)])
        self.assertEqual(rows["dropped"], ["d.gone"])

    def test_records_softer_than_upstream_come_first(self):
        old = summarize({"a.fine": entry("Recommended"), "z.soft": entry("Recommended")})
        rows = compare(old, {"a.fine": entry("Expert"), "z.soft": entry("Unsafe")}, {"a.fine": "caution", "z.soft": "delete"})
        self.assertEqual([row[0] for row in rows["levels"]], ["z.soft", "a.fine"])
        self.assertIn("`z.soft`: delete to unsafe (delete here, softer than UAD-NG)", render(rows))

    def test_only_the_baseline_is_ever_written(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            for name in compare_uad.CATEGORIES:
                (root / f"{name}.json").write_text('[{"id": "a.same", "removal": "delete"}]' if name == "oem" else "[]", encoding="utf-8")
            (root / "uad_lists.json").write_text(json.dumps(self.uad), encoding="utf-8")
            before = {file.name: file.read_bytes() for file in root.iterdir()}
            baseline = root / "baselines/uad-ng.json"
            for extra, written in (([], False), (["0" * 40, "--accept"], True)):
                output = io.TextIOWrapper(io.BytesIO(), encoding="utf-8")
                with mock.patch.multiple(compare_uad, ROOT=root, BASELINE=baseline), contextlib.redirect_stdout(output), contextlib.redirect_stderr(io.StringIO()), \
                        mock.patch.object(sys, "argv", ["compare_uad.py", "--file", str(root / "uad_lists.json"), *extra]):
                    compare_uad.main()
                self.assertEqual({file.name: file.read_bytes() for file in root.iterdir() if file.is_file()}, before)
                self.assertEqual(baseline.exists(), written)
            self.assertEqual(json.loads(baseline.read_text(encoding="utf-8")), {"source": "UAD-NG uad_lists.json", "commit": "0" * 40, "packages": summarize(self.uad)})

    def test_unknown_level_is_an_error(self):
        with self.assertRaisesRegex(ValueError, "a.same"):
            summarize({"a.same": entry("Optional")})


if __name__ == "__main__":
    unittest.main(verbosity=2)
