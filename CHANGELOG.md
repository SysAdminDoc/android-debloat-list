# Changelog

## Unreleased

- Removed an automation app record whose Play Store link never existed and whose project is no longer public. The dataset now has 5,480 package records.
- Raised six packages to `unsafe` after owners reported boot loops or phones they could no longer unlock. Each one now says what failed, on which device, and links to the report.
- Moved eleven packages from `delete` to `caution`. Removing them broke Quick Settings, the SIM card manager, battery protection, Mobile networks or other parts of Settings on the phones named in each warning.
- Added a warning to `com.unisoc.phone`, which stopped a Realme RMX3834 from sending text messages when it was disabled.
- Fixed the package pages in the Light, Rust, Coal and Navy themes. In Rust, the "Keep this package installed." note was almost the same colour as its background.
- Turned on GitHub Issues and rewrote the correction form so it asks for the package ID, phone model, Android or ROM version and what happened. Every package page has a link that opens it with the ID filled in.

## Android Debloat List v0.1.0 (2026-09-09)

First versioned reference release for the SysAdminDoc fork.

- Rewrote the README around package lookup, offline downloads and the fork's dataset snapshot.
- Made removal classifications and missing research explicit. The underlying 5,481 package records and 47 suggestion lists are unchanged.
- Refreshed the existing reference browser with readable risk labels, category navigation and replacement details.
- Repaired the mdBook build configuration, replaced the no-op test script and added checked offline packaging.
- Prevented three capitalization-only ID pairs from overwriting each other's pages on Windows. The package identifiers themselves are unchanged.
- Preserved the original source and all captured browser reviews.

The dataset itself was last changed on 2026-05-14. This version is a presentation and packaging release, not a fresh device-safety review.
