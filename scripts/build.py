#!/usr/bin/env python3
"""Build a checked, deterministic offline reference. No network or device access."""
# SPDX-License-Identifier: AGPL-3.0-or-later
import argparse
from collections import Counter
import hashlib
from html.parser import HTMLParser
import json
from pathlib import Path
import posixpath
import re
import shutil
import subprocess
import sys
from urllib.parse import unquote, urlsplit
import zipfile

ROOT = Path(__file__).resolve().parents[1]
CATEGORIES = ("aosp", "carrier", "google", "misc", "oem")
PROJECT = "https://github.com/SysAdminDoc/android-debloat-list"
LICENSE_ID = "AGPL-3.0-or-later"
# Raise this when a field in the merged data file is removed, renamed or changes meaning. New fields don't count.
DATA_SCHEMA_VERSION = 1
# These names carry no version, so releases/latest/download/NAME always answers with the newest file.
DATA_FILE = "android-debloat-list.json"
DATA_INFO_FILE = "android-debloat-list.info.json"


def load_json(file):
    return json.loads(Path(file).read_text(encoding="utf-8"))


def safe_clean(directory, root=ROOT):
    """Only remove the three known generated trees, never linked paths."""
    directory, root = Path(directory).absolute(), Path(root).resolve()
    allowed = {root / "dist", root / "browser/src", root / "browser/book"}
    if directory not in allowed or directory.resolve() != directory:
        raise ValueError(f"Refusing unexpected or linked build directory: {directory}")
    if not directory.exists():
        return
    for item in [directory, *directory.rglob("*")]:
        if item.is_symlink() or item.resolve() != item.absolute():
            raise ValueError(f"Refusing linked build entry: {item}")
    shutil.rmtree(directory)


class Links(HTMLParser):
    def __init__(self):
        super().__init__()
        self.links = []
        self.ids = set()

    def handle_starttag(self, tag, attrs):
        for key, value in attrs:
            if key in ("href", "src") and value:
                self.links.append(value)
            elif key == "id" and value:
                self.ids.add(value)


def validate_links(files):
    """Check every local link in the pages, and the section it points to when it names one."""
    checks = 0
    broken = []
    pages = {}
    for name, content in files.items():
        if name.startswith("reference/") and name.endswith(".html"):
            pages[name] = Links()
            pages[name].feed(content.decode("utf-8"))
    links = [(name, link) for name, page in pages.items() for link in page.links]
    # lookup.js loads the search data, so no page links to it.
    if "reference/packages.js" in files:
        links += [("reference/packages.js", link) for link in search_links(files["reference/packages.js"])]
    for name, link in links:
        parsed = urlsplit(link)
        if parsed.scheme or parsed.netloc or not (parsed.path or parsed.fragment):
            continue
        target = posixpath.normpath(posixpath.join(posixpath.dirname(name), unquote(parsed.path))) if parsed.path else name
        if parsed.path.endswith("/"):
            target += "/index.html"
        if target not in files or (parsed.fragment and target in pages and unquote(parsed.fragment) not in pages[target].ids):
            broken.append(f"Broken local link in {name}: {link}")
        checks += 1
    if broken:
        raise ValueError("\n".join(broken[:20]) + f"\n{len(broken)} broken local links.")
    return checks


def search_data(content):
    match = re.fullmatch(r"window\.adl_packages = (\{.*\});\n", content.decode("utf-8"))
    if not match:
        raise ValueError("The search data in packages.js can't be read")
    return json.loads(match[1])


def check_search_data(content, ids):
    """The search has to offer exactly the packages in the data files, each one once."""
    found = Counter(row[0] for row in search_data(content)["packages"])
    wrong = sorted((found - Counter(ids)) + (Counter(ids) - found))
    if wrong:
        raise ValueError(f"The search data and the package lists don't match: {', '.join(wrong[:10])}")


def search_links(content):
    """Every page the search can open, built the way lookup.js builds it."""
    data = search_data(content)
    return [f"bloatware/{row[5] if len(row) > 5 else row[0]}.html" for row in data["packages"]] + [page[1] for page in data["pages"]]


def write_checksums(directory):
    """List every file in the release folder, so one can't be left out."""
    sums = {file.name: hashlib.sha256(file.read_bytes()).hexdigest() for file in sorted(directory.iterdir())}
    (directory / "SHA256SUMS.txt").write_text("".join(f"{value}  {name}\n" for name, value in sums.items()), encoding="utf-8", newline="\n")
    return sums


def write_archive(target, files, version, info):
    data_date = info["date"]
    manifest = {
        "project": "Android Debloat List",
        "version": version,
        "dataset_snapshot": data_date,
        "packages": info["packages"],
        "suggestion_lists": info["suggestion_lists"],
        "files": [{"path": name, "bytes": len(data), "sha256": hashlib.sha256(data).hexdigest()}
                  for name, data in sorted(files.items())],
    }
    entries = dict(files)
    entries["manifest.json"] = (json.dumps(manifest, indent=2, ensure_ascii=False) + "\n").encode()
    with zipfile.ZipFile(target, "x", compression=zipfile.ZIP_DEFLATED, compresslevel=9) as archive:
        for name, data in sorted(entries.items()):
            if name.startswith("/") or "\\" in name or ".." in name.split("/"):
                raise ValueError(f"Unsafe archive path: {name}")
            info = zipfile.ZipInfo(name, date_time=(*map(int, data_date.split("-")), 0, 0, 0))
            info.compress_type = zipfile.ZIP_DEFLATED
            info.external_attr = 0o100644 << 16
            archive.writestr(info, data, compresslevel=9)
    with zipfile.ZipFile(target) as archive:
        if archive.testzip() is not None:
            raise ValueError("Archive CRC verification failed")
    return manifest


def release_data(root, version, data_date):
    """Merge the five lists and the suggestion lists into one file, and describe it in a second one."""
    root = Path(root)
    packages = []
    for category in CATEGORIES:
        for record in load_json(root / f"{category}.json"):
            if "category" in record:
                raise ValueError(f"{record['id']} already has a category field")
            packages.append({"id": record["id"], "category": category, **record})
    suggestions = {file.stem: load_json(file) for file in sorted((root / "suggestions").glob("*.json"))}
    translations = {file.stem: load_json(file) for file in sorted((root / "translations").glob("*.json"))}
    head = {
        "name": "android-debloat-list",
        "version": version,
        "date": data_date,
        "schema_version": DATA_SCHEMA_VERSION,
        "license": LICENSE_ID,
        "homepage": PROJECT,
        "sources": [
            {"name": "Android Debloat List", "url": "https://github.com/MuntashirAkon/android-debloat-list",
             "license": LICENSE_ID},
            {"name": "Universal Android Debloater Next Generation",
             "url": "https://github.com/Universal-Debloater-Alliance/universal-android-debloater-next-generation",
             "license": "GPL-3.0", "reviewed_commit": load_json(root / "baselines/uad-ng.json")["commit"]},
            {"name": "CleanYourTV", "url": "https://github.com/Gathin23/cleanyourtv", "license": "MIT",
             "license_text": PROJECT + "/blob/master/docs/licenses/cleanyourtv-MIT.txt"},
        ],
    }
    data = {**head, "packages": packages, "suggestions": suggestions, "translations": translations}
    content = (json.dumps(data, ensure_ascii=False, separators=(",", ":")) + "\n").encode()
    info = {**head, "packages": len(packages), "suggestion_lists": len(suggestions), "languages": ["en", *translations],
            "file": {"name": DATA_FILE, "bytes": len(content), "sha256": hashlib.sha256(content).hexdigest()}}
    return {DATA_FILE: content, DATA_INFO_FILE: (json.dumps(info, indent=2, ensure_ascii=False) + "\n").encode()}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--php", default=shutil.which("php"))
    parser.add_argument("--mdbook", default=shutil.which("mdbook"))
    args = parser.parse_args()
    if not args.php or not args.mdbook:
        parser.error("Install PHP and mdBook, or supply --php and --mdbook paths.")
    version = (ROOT / "VERSION").read_text(encoding="utf-8").strip()
    if not re.fullmatch(r"\d+\.\d+\.\d+", version):
        raise ValueError("Invalid VERSION")
    book_version = subprocess.run([args.mdbook, "--version"], check=True, capture_output=True, text=True)
    if book_version.stdout.strip() != "mdbook v0.5.4":
        raise ValueError("This release is verified with mdBook 0.5.4. Use that version.")
    (ROOT / "build").mkdir(exist_ok=True)
    log_path = ROOT / "build/release-build.log"
    with log_path.open("w", encoding="utf-8") as log:
        def run(command):
            result = subprocess.run(command, cwd=ROOT, stdout=log, stderr=subprocess.STDOUT)
            if result.returncode:
                raise RuntimeError(f"Command failed ({result.returncode}). Read {log_path}")
        run([args.php, "scripts/lint.php"])
        run([args.php, "scripts/test.php"])
        run([sys.executable, "scripts/test_build.py"])
        run([sys.executable, "scripts/test_compare_uad.py"])
        for directory in ("browser/src", "browser/book", "dist"):
            safe_clean(ROOT / directory)
        run([args.php, "scripts/browser_generator.php"])
        run([args.mdbook, "build", "browser"])
    info = json.loads(subprocess.run([args.php, "scripts/dataset_info.php"], cwd=ROOT, check=True, capture_output=True, text=True).stdout)

    files = {}
    def add_tree(directory, prefix):
        for file in sorted(directory.rglob("*")):
            if file.is_symlink() or file.resolve() != file.absolute():
                raise ValueError(f"Refusing linked source: {file}")
            if file.is_file() and "__pycache__" not in file.parts and not file.name.endswith(".pyc"):
                files[prefix + file.relative_to(directory).as_posix()] = file.read_bytes()

    add_tree(ROOT / "browser/book", "reference/")
    # mdBook always writes its contents list of every page. The template has its own sidebar and never loads it.
    for name in [name for name in files if re.fullmatch(r"reference/toc(-\w+)?\.(js|html)", name)]:
        del files[name]
    for category in CATEGORIES:
        files[f"data/{category}.json"] = (ROOT / f"{category}.json").read_bytes()
        files[f"source/{category}.json"] = files[f"data/{category}.json"]
    for folder in ("schema", "suggestions", "translations"):
        add_tree(ROOT / folder, f"data/{folder}/")
    for folder in ("schema", "suggestions", "translations", "baselines", "scripts", "docs", "assets"):
        add_tree(ROOT / folder, f"source/{folder}/")
    for file in ("README.md", "CHANGELOG.md", "ROADMAP.md", "VERSION", "LICENSE", "COPYING", "CONTRIBUTING.md", ".gitignore", ".gitattributes", "THIRD-PARTY-NOTICES.txt"):
        files[f"source/{file}"] = (ROOT / file).read_bytes()
    for file in (ROOT / "browser").iterdir():
        if file.is_file():
            files["source/browser/" + file.name] = file.read_bytes()
    add_tree(ROOT / "browser/theme", "source/browser/theme/")
    # The archive has no Git history, so its source tree carries the data date.
    files["source/DATASET_DATE"] = (info["date"] + "\n").encode()
    offline = (ROOT / "docs/OFFLINE.md").read_text(encoding="utf-8")
    files["README.md"] = offline.replace("{{VERSION}}", version).replace("{{DATA_DATE}}", info["date"]).encode()
    files["LICENSE"] = (ROOT / "LICENSE").read_bytes()
    files["THIRD-PARTY-NOTICES.txt"] = (ROOT / "THIRD-PARTY-NOTICES.txt").read_bytes()
    add_tree(ROOT / "docs/licenses", "licenses/")
    checks = validate_links(files)
    expected = info["packages"]
    actual = sum(name.startswith("reference/bloatware/") and name.endswith(".html") for name in files)
    if actual != expected:
        raise ValueError(f"Expected {expected} package pages, found {actual}")
    check_search_data(files.get("reference/packages.js", b""), [item["id"] for category in CATEGORIES for item in load_json(ROOT / f"{category}.json")])
    (ROOT / "dist").mkdir()
    target = ROOT / f"dist/android-debloat-list-v{version}-offline.zip"
    manifest = write_archive(target, files, version, info)
    merged = release_data(ROOT, version, info["date"])
    if json.loads(merged[DATA_INFO_FILE])["packages"] != expected:
        raise ValueError("The merged data file is missing package records")
    for name, content in merged.items():
        (ROOT / "dist" / name).write_bytes(content)
    digest = write_checksums(ROOT / "dist")[target.name]
    print(json.dumps({"version": version, "package_pages": actual, "local_links_checked": checks,
                      "files": len(manifest["files"]), "bytes": target.stat().st_size, "sha256": digest}))


if __name__ == "__main__":
    try:
        main()
    except (OSError, ValueError, RuntimeError, subprocess.CalledProcessError, zipfile.BadZipFile) as error:
        print(f"Build failed: {error}", file=sys.stderr)
        raise SystemExit(1)
