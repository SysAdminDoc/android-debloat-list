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

### P2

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

- [ ] P3 — Allow translated labels, notes and warnings
  Why: Warnings matter most to readers who don't read English, and the list has no place for a translation.
  Evidence: issue 79; inline `translations` object at https://github.com/mledoze/countries
  Touches: a new folder outside the repository root for translation files, schema/, scripts/lint.php, scripts/reference.php, docs/schema.md
  Acceptance: WHEN a translation file for a language exists, the system SHALL show its text with the English original one step away, fall back to English for missing entries, and flag a translation whose English source changed later.
  Complexity: L
