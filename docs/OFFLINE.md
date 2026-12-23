# Android Debloat List v{{VERSION}}

Open `reference/index.html` to browse this snapshot. Use a browser with JavaScript enabled for search. You don't need PHP, Python or mdBook to read the reference.

- `reference/` contains the complete static browser.
- `data/` contains the original JSON lists, suggestion categories, schemas and any translations.
- `source/` contains the source and build instructions for this edition.
- `LICENSE` is the AGPL-3.0-or-later license retained from upstream.
- `THIRD-PARTY-NOTICES.txt` covers the reference renderer and its bundled assets.
- `manifest.json` lists each included file's size and SHA-256 hash.

This is a reference, not an installer or device-management application. The data last changed on {{DATA_DATE}}. Most records have no result from a named phone, and each page says what evidence it has.

Search by any part of a package ID or label, or by a word from its notes, warning, phone names or CVE numbers. You can narrow the results by level or category. `reference/check-list.html` checks a whole list at once: paste the output of `adb shell pm list packages` and it shows the recorded level of each package. Nothing you type or paste leaves your computer. Read the recorded notes and warnings before you consider changing a device. `reference/reading-guide.html#undo-a-change` has the commands that restore a package, and explains why Android 17 refuses to uninstall built-in apps. External references and the App Manager link open another website or application only when followed.

Project: https://github.com/SysAdminDoc/android-debloat-list
Upstream: https://github.com/MuntashirAkon/android-debloat-list
