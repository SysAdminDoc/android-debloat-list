# Android Debloat List

[![Version](https://img.shields.io/badge/version-0.1.0-168c78)](https://github.com/SysAdminDoc/android-debloat-list/releases/tag/v0.1.0) [![License](https://img.shields.io/badge/license-AGPL--3.0--or--later-blue)](LICENSE) [![Platform](https://img.shields.io/badge/platform-Android%20reference-3ddc84)](docs/schema.md)

Look up an Android package before you change it. This reference brings together recorded package purposes and removal classifications, with replacement notes where they're available.

**More than 5,000 package records in five lists.** Read the JSON directly or browse the searchable offline reference. This repository isn't a debloating app and cannot remove packages from your phone.

[Download the offline reference](https://github.com/SysAdminDoc/android-debloat-list/releases/download/v0.1.0/android-debloat-list-v0.1.0-offline.zip) · [Read the data format](docs/schema.md) · [Build it locally](docs/development.md)

![The offline reference overview with package counts, search guidance and a visible safety notice](assets/screenshots/reference-overview.png)

## Find what you need

| Your task | Start here |
| --- | --- |
| Look up a package | Extract the [offline ZIP](https://github.com/SysAdminDoc/android-debloat-list/releases/download/v0.1.0/android-debloat-list-v0.1.0-offline.zip), open `reference/index.html` and use its search button. In v0.1.0, type the start of an ID or of a word in the name. Later releases find any part of either one. |
| Check every package on your phone at once | Releases after v0.1.0 have a page called Check a package list. Paste the output of `adb shell pm list packages` there. It works offline and sends nothing. To use it today, [build the reference yourself](docs/development.md). |
| Use the records in another tool | Read [the JSON format](docs/schema.md). This is the ADL format, not the UAD-NG schema. Releases after v0.1.0 also have [everything in one file](docs/schema.md#one-file-for-other-tools) with a version and a checksum. |
| Check a recorded alternative | Open the matching file in [suggestions/](suggestions) or follow Replacement notes in the browser. Some categories are empty. |
| Correct an entry | [Report a wrong record](https://github.com/SysAdminDoc/android-debloat-list/issues/new?template=request_change.yml) with your phone model and Android version. To edit the data yourself, read [CONTRIBUTING.md](CONTRIBUTING.md). |

You don't need PHP or a connected phone to read the download. Search runs locally with JavaScript enabled. External references and the optional App Manager link open another site or app only when you follow them.

## Read the warning before the classification

The dataset's `delete` value means the entry recommends removal. **It does not mean removal is safe on every device.** ROMs, carrier builds and installed apps differ. Missing dependency information isn't proof that a package is unused.

The browser distinguishes recorded package notes from general safety guidance. `unsafe` entries stay clearly marked even when their original record has no separate warning.

![An unsafe package entry showing the exact package ID, a keep-installed warning and recorded notes](assets/screenshots/unsafe-package.png)

No phone was debloated to produce these screenshots. They're real captures of this release's offline reference, not an Android app or a simulated removal result.

## What's in this snapshot?

| File | Coverage |
| --- | --- |
| [aosp.json](aosp.json) | Android Open Source Project packages |
| [carrier.json](carrier.json) | Carrier packages |
| [google.json](google.json) | Google packages |
| [misc.json](misc.json) | Other packages |
| [oem.json](oem.json) | Device-maker packages, by far the largest list |

The reference states its own record counts and the date the data last changed. Run `php scripts/dataset_info.php` to get them for a checkout.

Most records came from other lists, and only some name a phone they were tested on. Many have no readable label, some `unsafe` ones have no explanation, and a few replacement lists are empty. The reference marks those gaps and doesn't fill them with guesses.

## Build and inspect

Install PHP 8.4+, mdBook 0.5.4 and Python 3.11+. Then run:

```sh
php scripts/lint.php
php scripts/test.php
python scripts/build.py
```

The build produces `dist/android-debloat-list-v0.1.0-offline.zip`. It includes the reference, unchanged JSON data, source and license notices. Beside it are the merged data file and its description. See [Build and verify](docs/development.md) for tool paths and release checks.

The source ZIP and SHA-256 checksums are on the [release page](https://github.com/SysAdminDoc/android-debloat-list/releases/tag/v0.1.0).

## Fork and license

This is the **SysAdminDoc fork** of [Android Debloat List](https://github.com/MuntashirAkon/android-debloat-list), created by Muntashir Al-Islam and contributors. It includes records derived from [UAD-NG](https://github.com/Universal-Debloater-Alliance/universal-android-debloater-next-generation), plus additions recorded in this fork's history. The projects are not automatically synchronized.

The [upstream online browser](https://muntashirakon.github.io/android-debloat-list/) is a separate edition and may contain different data. Download this fork's release when you need the snapshot described here.

Copyright (C) 2022 Muntashir Al-Islam. Distributed under [AGPL-3.0-or-later](LICENSE), without warranty. The original [COPYING](COPYING) is retained unchanged.

[Changelog](CHANGELOG.md) · [Remaining data review](ROADMAP.md) · [Originals and presentation reviews](assets/concepts/2026-09-09-marketing)
