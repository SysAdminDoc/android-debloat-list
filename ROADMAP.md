# Android Debloat List roadmap

## v0.1.0 delivery

Release publication and download verification are recorded with the GitHub release. They do not mark the data-review items below complete.

## Next data review

- Investigate the 278 unsafe records without package-specific warning text.
  Research note, 2026-12-22: published reports already describe the failure for some of these, including UAD-NG issues 1353 (`com.android.uwb.resources`) and 1107 (`com.android.location.fused`).
- Add source-backed labels where IDs are currently the only name.
  Research note, 2026-12-22: https://sysapps.bayton.org/ has a device-observed name for 1,273 of the 4,074. Its site states no data licence, so get permission before any bulk use.
- Review replacement-app availability and device-specific evidence before updating any recommendation.
  Research note, 2026-12-22: three suggested apps are gone or archived (`com.iven.musicplayergo`, `com.shadow.blackhole`, `com.bnyro.recorder`), and 47 `replace` records point at an empty list. Device-specific evidence is covered by the P0 and P1 items below.

No bulk data refresh or removal-policy change is included in the presentation release.

## Research-Driven Additions

Each item names the evidence behind it. Issue numbers without a project name belong to MuntashirAkon/android-debloat-list.

### P0

- [ ] P0 — Restore a working way to report a wrong record
  Why: The README, reading guide and contributing guide all send corrections to a page that returns 404.
  Evidence: https://github.com/SysAdminDoc/android-debloat-list has Issues turned off; three issue forms already exist in `.github/ISSUE_TEMPLATE/`.
  Touches: repository settings, README.md, CONTRIBUTING.md, browser/reading-guide.md, .github/ISSUE_TEMPLATE/request_change.yml
  Acceptance: WHEN a reader follows any "report a correction" link, the system SHALL open a form that requires the package ID, device model, Android or ROM version, and what happened.
  Complexity: S

- [ ] P0 — Raise six records to `unsafe` where reports describe boot loops or a locked phone
  Why: These are listed as `delete` or `caution`, and a reader who follows them can lose the phone.
  Evidence: UAD-NG issues 1333 (`jp.co.omronsoft.iwnnime.ml`), 1168 (`com.google.android.overlay.gmsconfig.photos`), 1104 (`com.oplus.exsystemservice`) and 1401 (`com.android.networkstack.tethering.inprocess`); https://github.com/0x192/universal-android-debloater/issues/713 (`com.lenovo.ue.device`); UAD-NG's current entry and this list's own warning for `com.oplus.safecenter`.
  Touches: carrier.json, google.json, oem.json, scripts/test.php
  Acceptance: WHEN any of the six records is read, the system SHALL return `unsafe`, a warning that names the failure and the reported device or OS, and a link to the report in `web`.
  Complexity: S

- [ ] P0 — Correct eleven `delete` records that break Settings, SIM, Quick Settings or system updates
  Why: The reports name a specific function lost on a specific phone, and the records say nothing about it.
  Evidence: issues 91 (`com.miui.miservice`, `com.xiaomi.touchservice`), 88 (`com.samsung.oda.service`), 84 (`com.motorola.appforecast`, `com.motorola.aiservices`, `com.motorola.actions`, `com.google.android.apps.wallpaper`) and 73 (`com.transsion.batterylab`, `com.transsion.zahooc`); UAD-NG issue 1394 (`com.samsung.android.smartsuggestions`); UAD-NG's current entry for `com.motorola.setup`.
  Touches: google.json, oem.json
  Acceptance: WHEN any of the eleven records is read, the system SHALL return a level other than `delete`, a warning that names the lost function and the reported device, and a link to the report. Where another device was reported unaffected, the warning says so.
  Complexity: S

- [ ] P0 — Make removal warnings readable in all five browser themes
  Why: In the Rust theme "Keep this package installed." has a contrast of 1.01:1, so the most important sentence on the page can't be seen.
  Evidence: `browser/custom.css` styles only the Ayu and Light themes, while the page menu offers Light, Rust, Coal, Navy and Ayu; https://www.w3.org/TR/WCAG22/ success criterion 1.4.3.
  Touches: browser/custom.css
  Acceptance: WHEN a package page is shown in any selectable theme, the system SHALL give the risk note, level tag, lead text, eyebrow text and links a contrast of at least 4.5:1.
  Complexity: S

### P1

- [ ] P1 — Report UAD-NG changes for review instead of only adding missing IDs
  Why: This is how the outdated levels got here: the last import skipped every package already listed.
  Evidence: `scripts/update_uad.php` is pinned to a 2025-07-18 commit; UAD-NG has changed 438 entries since then, and 125 packages here still carry the older level.
  Touches: scripts/update_uad.php (retire), a new report script in scripts/, a recorded baseline outside the repository root, docs/development.md
  Acceptance: WHEN a maintainer runs the report against a newer UAD-NG commit, the system SHALL list every changed level, rewritten description and new ID since the recorded baseline, and SHALL NOT write to any package file.
  Complexity: M

- [ ] P1 — Review the 115 listed packages that UAD-NG has made stricter since 2025-07-18
  Why: Someone reported a problem or a maintainer reassessed the package, and readers here still see the softer level.
  Evidence: comparison of UAD-NG's `uad_lists.json` at 2025-07-18 and 2026-11-05 with the five files here.
  Touches: aosp.json, carrier.json, google.json, misc.json, oem.json
  Acceptance: WHEN the review ends, each of the 115 records SHALL either carry a level at least as strict as UAD-NG's or a note that gives the reason it differs. Unused overlays may stay as they are with that note. Nine of the 115 are already covered by the P0 items.
  Complexity: L

- [ ] P1 — Explain Android 17's uninstall refusal and how to undo a change
  Why: The reference tells readers to keep a recovery plan and never says what one is, and a `delete` entry may not be possible on Android 17.
  Evidence: https://android.googlesource.com/platform/frameworks/base/+/refs/tags/android-17.0.0_r1/services/core/java/com/android/server/pm/PackageManagerShellCommand.java (lines 2286 to 2291); UAD-NG issue 1436; https://github.com/CHerSun/android-17-uninstall
  Touches: browser/reading-guide.md, scripts/reference.php, docs/OFFLINE.md
  Acceptance: WHEN a reader opens the reading guide, the system SHALL show the Android 17 error text, the difference between disabling and uninstalling, the commands that restore each, the need to enable USB debugging first, and a warning that a system update can bring packages back. Every package page links to that section.
  Complexity: S

- [ ] P1 — Find packages by any part of their name
  Why: Searching `honeyboard`, `securitycenter`, `samsungapps` or `smartsuggestions` returns nothing, and `systemui` leaves out `com.android.systemui`.
  Evidence: mdBook's tokenizer splits on spaces and hyphens only, so a dotted ID is one word that matches only from its start.
  Touches: scripts/reference.php, scripts/browser_generator.php, scripts/test.php
  Acceptance: WHEN a reader searches each of those five terms offline, the system SHALL show the matching package in the first five results, and an exact ID SHALL still rank first.
  Complexity: S

- [ ] P1 — Add an optional per-device result to package records
  Why: The same package can be harmless on one phone and break another, and free text can't be filtered or checked.
  Evidence: UAD-NG issues 1107, 1164 and 1373; https://github.com/samolego/Canta/issues/405; PhoneFork and AppManagerNG each keep a separate override for the same Galaxy A57 report.
  Touches: schema/bloatware_list.json, scripts/lint.php, scripts/reference.php, docs/schema.md, CONTRIBUTING.md
  Acceptance: WHEN a record carries results, each SHALL hold the device or ROM, OS version, action (uninstalled or disabled), outcome, date and source link; the page lists them, lint rejects an incomplete one, and a consumer that ignores the field still reads the record.
  Complexity: M

- [ ] P1 — Record published vulnerabilities on 17 listed packages
  Why: A reader deciding about `com.transsion.agingfunction` should know that any app can use it to factory-reset the phone.
  Evidence: https://cert.pl/en/posts/2024/12/CVE-2024-10576/, https://cert.pl/en/posts/2024/12/CVE-2024-12993/ and https://github.com/CVEProject/cvelistV5 (CVE-2023-38290, 38294, 38295, 38297; CVE-2024-3701, 4988, 5163, 7697, 10018, 11206, 12603; CVE-2025-0590, 1298, 1532, 3698, 4737, 67264; CVE-2026-5804, 89226); issues 19 to 25 and 35.
  Touches: misc.json, oem.json, schema/bloatware_list.json if a field is added
  Acceptance: WHEN one of these packages is read, the system SHALL show the CVE number, the affected versions, the fix if one was published, and the advisory link. It SHALL NOT say that removal fixes the flaw unless the advisory does.
  Complexity: M

- [ ] P1 — Stop listing apps that people install on purpose
  Why: Magisk, AdAway and NewPipe are `delete`, so a tool that removes every `delete` match can take out a root manager. Four of the 43 are also this list's own suggestions.
  Evidence: 43 records left from commit c10f024 in `misc.json`, 22 of them `delete`; none is among the 4,902 preinstalled packages at https://sysapps.bayton.org/
  Touches: misc.json, scripts/test.php, CONTRIBUTING.md
  Acceptance: WHEN the review ends, each of the 43 records SHALL either cite a device or carrier that ships it preinstalled or be removed, and CONTRIBUTING.md states that rule for new entries.
  Complexity: S

- [ ] P1 — Take counts and the snapshot date from the data
  Why: The published date is 2026-05-14, but the data last changed on 2026-11-27, and the README gives 481 records for `misc.json` where there are 480.
  Evidence: `scripts/build.py:77`, `scripts/reference.php:128`, `scripts/browser_generator.php:46`, README.md:41-46, browser/README.md:24, browser/reading-guide.md:22
  Touches: scripts/build.py, scripts/reference.php, scripts/browser_generator.php, scripts/test.php, README.md, browser/README.md, browser/reading-guide.md, docs/OFFLINE.md, docs/schema.md
  Acceptance: WHEN a package record changes, the next build SHALL show the new counts and data date in the page footer, overview, replacement index and manifest with no source edit. Hand-written pages either use the generated values or don't state them.
  Complexity: M

- [ ] P1 — Reject malformed records before they ship
  Why: The JSON Schemas accept misspelled keys and invalid IDs, lint doesn't use them, and four broken links are already published.
  Evidence: `schema/bloatware_list.json`; malformed `web` values in `com.amazon.avod.thirdpartyclient`, `com.trustonic.tuiservice`, `com.qualcomm.qti.lpa` and `com.qualcomm.qti.qmmi`; `$id` still points at the parent project.
  Touches: schema/bloatware_list.json, schema/suggestion_list.json, scripts/lint.php, oem.json, carrier.json, google.json, misc.json
  Acceptance: WHEN a record has an unknown key, an invalid package ID, a duplicate ID, a `web` value that isn't one http or https URL, or a dependency on an unlisted package without a note, lint SHALL fail and name the record. The four malformed links are repaired and the 18 dead ones replaced or removed.
  Complexity: M

- [ ] P1 — Add the 45 packages that only UAD-NG lists
  Why: They include `com.android.permissioncontroller` and two insulin pump apps, and a missing record tells a reader nothing.
  Evidence: UAD-NG `uad_lists.json` as of 2026-11-05; issue 87 asks for one of them (`com.xiaomi.aiservice`).
  Touches: aosp.json, carrier.json, google.json, misc.json, oem.json, scripts/test.php
  Acceptance: WHEN any of the 45 IDs is searched, the system SHALL show a record with its source. `com.android.permissioncontroller`, `com.insulet.myblue.pdm` and `com.insulet.myblue.pdmsystem` SHALL be `unsafe`.
  Complexity: M

### P2

- [ ] P2 — Show on each page what evidence a record has
  Why: 2,201 of 3,054 `delete` records have no link and name no device or OS version, and the page doesn't say so.
  Evidence: count of the five package files on 2026-12-22; `verification` field at https://github.com/jparedesDS/cleanyourphone/blob/main/catalog/SOURCES.md
  Touches: scripts/reference.php, browser/reading-guide.md, scripts/test.php
  Acceptance: WHEN a package page is shown, the system SHALL state whether the record has a device result, a reference link only, or neither.
  Complexity: S

- [ ] P2 — Show the removal level in search results and let readers filter by it
  Why: Results are bare names capped at 20 with no total, so a reader must open each page to learn whether a package is unsafe.
  Evidence: `browser/book.toml` (`limit-results = 20`); generated search page.
  Touches: browser/book.toml, a script in browser/, browser/custom.css
  Acceptance: WHEN a search returns results, the system SHALL show each package's level and category, the total number of matches, and controls that limit results to one level or category. It works from `file://`.
  Complexity: M

- [ ] P2 — Add an offline page that checks a pasted package list
  Why: Readers start from the list on their own phone, not from one name.
  Evidence: UAD-NG issue 1306; bulk lookup at https://sysapps.bayton.org/; https://github.com/cyberresearch-us/android-debloat-advisor
  Touches: scripts/browser_generator.php, a script in browser/, browser/README.md
  Acceptance: WHEN a reader pastes `pm list packages` output with the network off, the system SHALL list each known package with its level and page link, list unknown ones as "not in this list", and send nothing anywhere.
  Complexity: M

- [ ] P2 — Move reference links out of descriptions
  Why: 623 descriptions contain a URL that tools reading `web` never see.
  Evidence: count of the five package files on 2026-12-22
  Touches: aosp.json, carrier.json, google.json, misc.json, oem.json
  Acceptance: WHEN the files are linted, no description SHALL contain a URL that is missing from `web`, and no other description text changes.
  Complexity: M

- [ ] P2 — Show dependencies in both directions
  Why: 41 of 54 `dependencies` links have no matching `required_by`, so the page of the package being removed doesn't warn about its dependents.
  Evidence: count of the five package files on 2026-12-22; `com.samsung.systemui.lockstar` is named as a dependency and isn't listed.
  Touches: scripts/reference.php, scripts/test.php
  Acceptance: WHEN package A depends on package B, the page for B SHALL list A even if B's record doesn't.
  Complexity: S

- [ ] P2 — Add phone packages requested in the parent project
  Why: Owners already supplied the names and what the packages do.
  Evidence: issues 66, 68, 74, 80 and 85, and https://github.com/MuntashirAkon/android-debloat-list/pull/92 (Nothing OS)
  Touches: aosp.json, google.json, oem.json, scripts/test.php
  Acceptance: WHEN one of the requested IDs is searched, the system SHALL show a record that cites the report and names the device. A level softer than `caution` needs a report of removal and restart.
  Complexity: M

- [ ] P2 — Cover preinstalled Android TV packages
  Why: 1,759 of the 1,934 packages in CleanYourTV's per-model lists aren't here, and 181 of those appear on ten or more lists.
  Evidence: https://github.com/Gathin23/cleanyourtv (MIT, 552 lists); issues 69 to 72
  Touches: google.json, oem.json, THIRD-PARTY-NOTICES.txt, scripts/test.php
  Acceptance: WHEN one of the 181 IDs is searched, the system SHALL show a record that names at least two TV models with their Android version and says whether a restart was reported. Tuner, input, remote and launcher packages SHALL NOT be `delete`.
  Complexity: L

- [ ] P2 — Meet WCAG 2.2 AA on the generated pages
  Why: Links inside text can't be told apart in the default theme, two sidebar targets are under 24 pixels, and single-key shortcuts fire while a screen reader is in use.
  Evidence: https://www.w3.org/TR/WCAG22/ criteria 1.4.1, 2.1.4, 2.5.8 and 4.1.2; https://github.com/rust-lang/mdBook/issues/1020; https://github.com/rust-lang/mdBook/issues/3274
  Touches: browser/custom.css, a script or theme override in browser/, scripts/build.py
  Acceptance: WHEN an accessibility scan runs on the overview, a package page and the search results, the system SHALL report no serious or critical finding from this repository's styles; `s` and `/` do nothing outside the search box; the no-JavaScript contents frame has a title.
  Complexity: M

- [ ] P2 — Publish one versioned data file with each release
  Why: Other tools fetch the five files straight from a branch and can't tell when the data or its shape changed.
  Evidence: issue 89; https://datapackage.org/recipes/data-package-version/; https://github.com/mdn/browser-compat-data; https://github.com/kyro206/ADB-App/blob/main/scripts/update-db.mjs
  Touches: scripts/build.py, scripts/test_build.py, docs/schema.md, README.md
  Acceptance: WHEN a release is built, the system SHALL produce one merged JSON file plus a descriptor with the data version, data date, schema version, licence, source projects, size and SHA-256. The five root files keep their names and shape.
  Complexity: M

- [ ] P2 — Turn on immutable releases
  Why: Files in the current release can be replaced after people have checked their hashes.
  Evidence: https://docs.github.com/en/code-security/concepts/supply-chain-security/immutable-releases; release v0.1.0 reports `immutable: false`.
  Touches: repository settings, docs/development.md
  Acceptance: WHEN the next release is published, GitHub SHALL report it as immutable with a release attestation, with every file attached before publication.
  Complexity: S

- [ ] P2 — Raise the stated PHP minimum to a supported version
  Why: PHP 8.2 stops getting security fixes on 2026-12-31.
  Evidence: https://www.php.net/supported-versions.php; README.md:50; docs/development.md:7
  Touches: README.md, docs/development.md
  Acceptance: WHEN a contributor reads the setup steps, the stated minimum SHALL be a version with security support through 2027 or later, and lint, tests and the generator pass on it.
  Complexity: S

### P3

- [ ] P3 — Drop the outdated Highlight.js from the reference
  Why: The bundled 10.1.1 is inside two published advisory ranges, and no page needs code highlighting.
  Evidence: https://github.com/advisories/GHSA-vfrc-7r7c-w9mx; https://github.com/advisories/GHSA-7wwv-vh3v-89cq
  Touches: a theme override in browser/, THIRD-PARTY-NOTICES.txt
  Acceptance: WHEN the reference is built, it SHALL contain no Highlight.js release older than 10.4.1, and pages load with no console error.
  Complexity: S

- [ ] P3 — Cut the repeated sidebar from every page
  Why: Each page builds about 16,800 elements because the full package list is in its sidebar, and the site is 155 MB.
  Evidence: measured on the generated site on 2026-12-22; https://github.com/rust-lang/mdBook/issues/704
  Touches: scripts/browser_generator.php, browser/book.toml, a theme override in browser/
  Acceptance: WHEN a package page is opened, it SHALL build fewer than 3,000 elements, and every package stays reachable from its category page and from search.
  Complexity: L

- [ ] P3 — Allow translated labels, notes and warnings
  Why: Warnings matter most to readers who don't read English, and the list has no place for a translation.
  Evidence: issue 79; inline `translations` object at https://github.com/mledoze/countries
  Touches: a new folder outside the repository root for translation files, schema/, scripts/lint.php, scripts/reference.php, docs/schema.md
  Acceptance: WHEN a translation file for a language exists, the system SHALL show its text with the English original one step away, fall back to English for missing entries, and flag a translation whose English source changed later.
  Complexity: L
