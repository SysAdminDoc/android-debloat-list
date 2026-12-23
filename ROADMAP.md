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

### P3

- [ ] P3 — Allow translated labels, notes and warnings
  Why: Warnings matter most to readers who don't read English, and the list has no place for a translation.
  Evidence: issue 79; inline `translations` object at https://github.com/mledoze/countries
  Touches: a new folder outside the repository root for translation files, schema/, scripts/lint.php, scripts/reference.php, docs/schema.md
  Acceptance: WHEN a translation file for a language exists, the system SHALL show its text with the English original one step away, fall back to English for missing entries, and flag a translation whose English source changed later.
  Complexity: L
