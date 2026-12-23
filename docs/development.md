# Build and verify

This is a data repository with a static reference browser. It doesn't build an APK or control an Android device.

## Tools

- [PHP](https://www.php.net/downloads.php) 8.4 or later, which gets security fixes until the end of 2028. The scripts are checked with PHP 8.4 and 8.6.
- [mdBook](https://rust-lang.github.io/mdBook/guide/installation.html) 0.5.4.
- Python 3.11 or later for the standard-library release builder.

Install the tools explicitly. No script installs software at runtime, and no hosted workflow is required.

```sh
php scripts/lint.php
php scripts/test.php
python scripts/build.py
```

If the tools aren't on PATH, use `python scripts/build.py --php /path/to/php --mdbook /path/to/mdbook`. On Windows, pass paths to the corresponding `.exe` files.

The build checks inputs before cleaning its own generated directories. It removes only `browser/src/`, `browser/book/` and `dist/`, refuses symbolic links, then generates the reference and writes a versioned offline ZIP, the merged data file with its description, and `SHA256SUMS.txt`. Tests also run before generation. A link to a page or section that doesn't exist stops the build, and so does a package that's missing from the search data. Linter diagnostics are saved in `build/lint-results.txt`, including every label that only repeats its ID; build output is in `build/release-build.log`.

## Run the reference

Extract the offline ZIP, then open `reference/index.html` in a browser. The bundled search works from local files with JavaScript enabled. No server, account or phone connection is needed. External references and the optional App Manager link leave the offline reference only when you follow them.

For a source preview:

```sh
php scripts/browser_generator.php
mdbook build browser
```

Open `browser/book/index.html`. Use the theme button to switch between dark and light. The search button finds packages by any part of an ID or label, and by the words in their notes, warnings, phone names and CVE numbers.

`scripts/test_browser.py` drives the finished pages in a headless browser and fails if one of them asks for anything outside the folder. It needs `pip install playwright` and `playwright install chromium`, so the release builder doesn't run it. Pass `--axe path/to/axe.min.js` to scan the pages for accessibility problems as well.

## Release checklist

1. Update `VERSION`, the README badge, `browser/book.toml` and `CHANGELOG.md`. Keep dataset freshness separate from the presentation version.
2. Run the full build. Verify all generated package pages and local links, then run `scripts/test_browser.py --axe path/to/axe.min.js` on the result. Open the extracted download once and try search and navigation there too.
3. Capture the actual browser in dark, light and narrow layouts. Preserve every attempt under `assets/concepts/` and record selected file hashes.
4. Commit the reviewed source. Create a source ZIP from that exact Git commit and add its hash to `SHA256SUMS.txt`.
5. Create the release as a draft with `gh release create vX.Y.Z --draft` and attach every file: both ZIPs, `android-debloat-list.json`, `android-debloat-list.info.json` and `SHA256SUMS.txt`. Compare the draft's file list with `dist/`.
6. Publish the draft. This repository uses GitHub's immutable releases, so from then on nobody can replace a file, add a forgotten one or move the tag. Only the title and notes can still change.
7. Run `gh release verify vX.Y.Z`, then download every file again and check it with `gh release verify-asset vX.Y.Z FILE` and `SHA256SUMS.txt`. The release API should report `immutable: true`.

If a published file turns out to be wrong, fix it in a new version.

The release builder doesn't push, deploy or contact a device. `scripts/publish_browser.sh` only builds locally. The old script's forced upstream push has been removed.

## Review UAD-NG changes

`baselines/uad-ng.json` records which UAD-NG commit was last reviewed. To see what changed after it, pass a newer commit:

```sh
python scripts/compare_uad.py COMMIT > uad-report.md
```

The report lists changed levels, new and dropped packages, and rewritten descriptions. Changes in spacing are ignored. The script never edits a package file. Read the linked reports, update the records by hand in your own words, and keep the stricter level unless you have a reason to write down. Then run the same command with `--accept` to record that commit as reviewed.

## Verification limits

Structural checks don't verify every package's behavior on every ROM. No phone was debloated for this release, and no replacement app was installed. A result under `device_results` comes from the report it links to, not from a test done here.

The linter applies both schemas, then checks what a schema can't: duplicate package IDs across files, missing suggestion lists, dependencies on unlisted packages, links that only appear in a description, and device results without an explanation. The page generator refuses to run on data that fails. Some IDs differ only by capitalization, so their generated filenames include a deterministic suffix to preserve all records on Windows. Missing optional labels and warnings remain visible data limitations.

The browser uses its own search (`browser/lookup.js`) and its own page template (`browser/theme/index.hbs`), because mdBook's search only matches the start of a word and its contents list repeats every category on every page. The generator writes the search data to `browser/src/packages.js`, about 1 MB, and pages load it the first time someone searches. After an mdBook update, run `mdbook init --theme` in an empty folder and compare its `index.hbs` with this one.
