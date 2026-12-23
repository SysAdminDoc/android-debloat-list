#!/usr/bin/env python3
"""Report what UAD-NG changed since the last review. Never writes a package file.

    python scripts/compare_uad.py COMMIT            compare a UAD-NG commit with the baseline
    python scripts/compare_uad.py --file LIST.json  compare a downloaded uad_lists.json instead
    python scripts/compare_uad.py COMMIT --accept   also record it as reviewed

The baseline holds a level and a description hash for each package, so it stays small and
doesn't copy UAD-NG's text.
"""
# SPDX-License-Identifier: AGPL-3.0-or-later
import argparse
import hashlib
import json
from pathlib import Path
import re
import sys
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
BASELINE = ROOT / "baselines/uad-ng.json"
CATEGORIES = ("aosp", "carrier", "google", "misc", "oem")
SOURCE = "https://raw.githubusercontent.com/Universal-Debloater-Alliance/universal-android-debloater-next-generation/{}/resources/assets/uad_lists.json"
LEVELS = {"Recommended": "delete", "Advanced": "replace", "Expert": "caution", "Unsafe": "unsafe"}
ORDER = list(LEVELS.values())


def summarize(uad):
    """Reduce UAD-NG's list to this project's level and a hash of each description."""
    result = {}
    for package, item in uad.items():
        if item.get("removal") not in LEVELS:
            raise ValueError(f"{package}: unknown UAD-NG level {item.get('removal')!r}")
        text = " ".join((item.get("description") or "").split())
        result[package] = [LEVELS[item["removal"]], hashlib.sha256(text.encode()).hexdigest()[:16]]
    return result


def compare(baseline, uad, ours):
    """List changed levels, rewritten descriptions, new IDs and dropped IDs."""
    new = summarize(uad)
    rows = {"levels": [], "descriptions": [], "added": [], "dropped": sorted(set(baseline) - set(new))}
    for package in sorted(new):
        level, text = new[package]
        if package not in baseline:
            rows["added"].append((package, level, ours.get(package)))
            continue
        old_level, old_text = baseline[package]
        if level != old_level:
            rows["levels"].append((package, old_level, level, ours.get(package)))
        if text != old_text:
            rows["descriptions"].append((package, uad[package].get("description") or ""))
    # Packages this list treats more lightly than UAD-NG does now come first.
    rows["levels"].sort(key=lambda row: (ORDER.index(row[3]) - ORDER.index(row[2]) if row[3] else 9, row[0]))
    return rows


def render(rows):
    lines = [f"# UAD-NG changes since the baseline\n\n## Changed levels ({len(rows['levels'])})\n"]
    for package, old, new, ours in rows["levels"]:
        note = "not listed here" if ours is None else f"{ours} here" + (", softer than UAD-NG" if ORDER.index(ours) < ORDER.index(new) else "")
        lines.append(f"- `{package}`: {old} to {new} ({note})")
    lines.append(f"\n## New packages ({len(rows['added'])})\n")
    lines += [f"- `{package}`: {level} ({'not listed here' if ours is None else ours + ' here'})" for package, level, ours in rows["added"]]
    lines.append(f"\n## Dropped packages ({len(rows['dropped'])})\n")
    lines += [f"- `{package}`" for package in rows["dropped"]]
    lines.append(f"\n## Rewritten descriptions ({len(rows['descriptions'])})\n")
    lines += [f"- `{package}`: {' / '.join(text.split(chr(10)))}" for package, text in rows["descriptions"]]
    return "\n".join(lines) + "\n"


def main():
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("commit", nargs="?", help="full UAD-NG commit hash")
    parser.add_argument("--file", type=Path, help="read a downloaded uad_lists.json")
    parser.add_argument("--accept", action="store_true", help="record this commit as the new baseline")
    args = parser.parse_args()
    if not args.commit and not args.file:
        parser.error("Give a UAD-NG commit or --file.")
    if (args.accept or not args.file) and not re.fullmatch(r"[0-9a-f]{40}", args.commit or ""):
        parser.error("Give the full 40-character commit hash.")
    if args.file:
        uad = json.loads(args.file.read_text(encoding="utf-8"))
    else:
        with urllib.request.urlopen(SOURCE.format(args.commit), timeout=60) as response:
            uad = json.load(response)
    baseline = json.loads(BASELINE.read_text(encoding="utf-8")) if BASELINE.exists() else {"packages": {}}
    ours = {item["id"]: item["removal"] for name in CATEGORIES
            for item in json.loads((ROOT / f"{name}.json").read_text(encoding="utf-8"))}
    sys.stdout.reconfigure(encoding="utf-8")
    print(render(compare(baseline["packages"], uad, ours)))
    if args.accept:
        BASELINE.parent.mkdir(exist_ok=True)
        lines = ",\n".join(f"  {json.dumps(key)}: {json.dumps(value)}" for key, value in sorted(summarize(uad).items()))
        BASELINE.write_text(f'{{\n "source": "UAD-NG uad_lists.json",\n "commit": "{args.commit}",\n "packages": {{\n{lines}\n }}\n}}\n', encoding="utf-8", newline="\n")
        print(f"Baseline updated to {args.commit}.", file=sys.stderr)


if __name__ == "__main__":
    main()
