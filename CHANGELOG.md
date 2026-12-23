# Changelog

## Unreleased

- Removed an automation app record whose Play Store link never existed and whose project is no longer public.
- Raised six packages to `unsafe` after owners reported boot loops or phones they could no longer unlock. Each one now says what failed, on which device, and links to the report.
- Raised six more packages to `unsafe`, because their own notes say calls need them. They are `com.android.phone.product.res.overlay`, `com.android.unisoc.telephony.server`, `com.vzw.apnlib`, `com.lge.ims`, `com.huawei.harmonyos.foundation` and `com.samsung.android.providers.contacts`.
- Moved 14 packages from `delete` or `replace` to `caution`, because their notes say that VoLTE, Wi-Fi calling, IMS or a virtual SIM needs them. Installing another app won't bring those back. `com.qualcomm.qtil.btdsda` moved too (call sound gets stuck on the earpiece without it), and so did `com.samsung.android.wcs.exstention`, which broke the UI on someone's Watch5.
- Built-in phone home screens below `unsafe` now tell you to make another launcher your default first. Fourteen of them had no warning at all.
- Moved Gboard, the AOSP keyboard, the Infinix emoji keyboard, Xiaomi's package installer and Mi Account from `replace` to `caution`. On some phones, removing one of these causes a boot loop or locks you out, even with another app installed.
- Added a warning to 81 packages below `unsafe` that says what can fail. Their notes mentioned a boot loop, a lockout, lost calls, a missing home screen or something else serious, but the warning box was empty. `com.huawei.aod` also went from `delete` to `caution`, because its notes said it isn't safe to remove.
- Moved eleven packages from `delete` to `caution`. Removing them broke Quick Settings, the SIM card manager, battery protection, Mobile networks or other parts of Settings on the phones named in each warning.
- Added a warning to `com.unisoc.phone`, which stopped a Realme RMX3834 from sending text messages when it was disabled.
- Raised `com.android.phone` to `unsafe`. It runs calls and the SIM card, and a Moto G Power stopped seeing its SIM without it. The old notes called it the dialer.
- Text in a record can't break its page anymore, or pull another file into it when the reference is built.
- Fixed the package pages in the Light, Rust, Coal and Navy themes. In Rust, the "Keep this package installed." note was almost the same color as its background.
- Turned on GitHub Issues and rewrote the correction form so it asks for the package ID, phone model, Android or ROM version and what happened. Every package page has a link that opens it with the ID filled in.
- Added device results to package records. Each one names a phone, its version, what was done and what happened, with a link to the report. Every package page now says whether it has a device result, only links, or neither. If only the name has a source, it says that too.
- Added instructions for undoing a change, and an explanation of why Android 17 refuses to uninstall built-in apps. Every package page links to them.
- A package page now lists the apps that depend on it even when only the other record says so.
- Record counts and the data date come from the data itself, on every page and in the download's `manifest.json`. The old pages said 2026-05-14 long after the data had changed.
- Copied 787 links that only appeared in descriptions into `web`, where other tools can read them. Repaired four malformed links and replaced or removed 18 dead ones.
- The linter now applies both JSON schemas and names the record for every error. It rejects unknown fields, bad links, repeated IDs and unexplained dependencies on packages that aren't listed.
- Reviewed every package that UAD-NG has moved to a stricter level since July 2025, 127 in all. No record here is softer than UAD-NG's on those anymore, and each one says what breaks. Many were settings overlays, which gain you almost nothing when removed and have crashed Settings on several phones.
- Raised `com.google.android.overlay.gmsconfig.searchselector` to `unsafe`. Removing it made most apps crash on Samsung and Xiaomi phones.
- Added warnings from UAD-NG's newer notes. On HyperOS 2.0, removing `com.google.android.networkstack.tethering` can lock you out of Developer options and USB debugging. Removing `miui.systemui.plugin` broke the status bar on a Redmi Note 11.
- Corrected the descriptions of the Mobile FeliCa apps, Pico TTS, ANGLE and the key provisioning service, which called them unknown or useless.
- Added `scripts/compare_uad.py`, which lists what UAD-NG changed since the last review and never edits package files. It replaces the old import script, which skipped every package already listed here.
- Added published vulnerabilities to 18 packages. You get the CVE number, what an attacker can do, the affected versions, the fix if there is one, and a link to the advisory. On some Infinix phones, `com.transsion.agingfunction` lets any app factory-reset the phone.
- Added 45 packages that only UAD-NG listed, with its list as their source. `com.android.permissioncontroller` and two Omnipod insulin pump apps are `unsafe`.
- Removed 41 apps that people install themselves, such as Magisk, AdAway, NewPipe and Bitwarden. No phone maker or carrier is known to ship them, and a tool that removes everything marked `delete` would have taken them out. Brave and X stay because HTC and Huawei shipped them.
- Search finds a package by any part of its ID or label, and by the words in its notes, warning, phone names and CVE numbers. The old search only matched the start of a word, so `honeyboard` found nothing. Results show the removal level and can be narrowed by level or category.
- Added an offline page that checks a pasted package list. Paste the output of `adb shell pm list packages` and it groups the packages by level, with a link to each record.
- Made the reference easier to use with a keyboard or screen reader. Links in text are underlined, the contents button works with both, and single letters no longer trigger shortcuts while you read.
- The offline download unpacks to less and searches faster. The search data went from 23 MB to about 1 MB, and the contents list isn't repeated on every page anymore.
- Removed the old Highlight.js program from the reference. The pages never needed it.
- Added 181 Android TV, Google TV and Fire TV packages from CleanYourTV's lists. Each one names at least two TVs it was turned off on and says whether the TV was restarted afterward. Packages that handle the tuner, inputs, remote or home screen are never listed for removal.
- Added warnings for TV packages that cost someone a function. A TCL 43C641 restarted every time it woke from standby without `com.tcl.usercenter`, and a Sony BRAVIA lost its USB network adapter without `com.sony.dtv.sonybugreportsys` or `com.sonyericsson.idd.agent`. On some MediaTek TVs, the remote's Input button stops working after a restart without `com.google.android.leanbacklauncher.partnercustomizer`.
- Added a warning to 36 Amazon packages to turn them back on before a Fire OS update. A Fire TV Stick 4K updated itself with 50 packages off, and then Settings and most apps wouldn't open until all of them were back on.
- Added two Fire TV packages to keep. The home screen stayed black on one stick with `com.amazon.imp` off, and its left menu stopped working on another without `com.amazon.ftvspatial`.
- Added 29 phone packages that owners asked for in the parent project, from Nothing, Motorola, Samsung, TECNO and Google phones. Nine existing records got their device, a clearer description or a stricter level.
- Each release now includes the whole dataset in one file, `android-debloat-list.json`, for other tools to use. A small companion file gives its version, data date, format version, sources, size and SHA-256. The five separate files haven't changed shape.
- Published releases are locked by GitHub from the next one on. Nobody can swap a file after you've checked its hash, and `gh release verify` confirms where it came from.
- Building the reference now needs PHP 8.4 or later. PHP 8.2 stops getting security fixes at the end of 2026.
- Labels, warnings and descriptions can now be translated. A page opens in the reader's language, the English original is one tap away, and anything missing stays in English. If the English changes later, the page says the translation is older and shows the English first. No translations are included yet. `CONTRIBUTING.md` explains how to add one.
- Named 464 packages that only had an ID and corrected 20 names that were guesses. Each one says where the name comes from, which is a store page, Android's source code or the phone that shows it. The old names still turn up in search.
- Added a warning to 97 `unsafe` packages that says what goes wrong without them. Most of it was buried in the notes, where the warning box and other tools didn't show it. Some come from newer reports. Disabling the fused location service put a Motorola and a Huawei phone in a boot loop, and uninstalling Samsung's time zone data did the same to a Galaxy A50.
- Checked every suggested replacement app. Three were gone, so Fossify Music Player takes over from both music apps and the screen recorder list is empty. Twelve others have corrected links, IDs or store details, and each app now shows its known limits and the day it was checked.
- Suggested an open-source clock, contacts app, phone app and launcher from the Fossify project. Those four lists used to be empty.

## Android Debloat List v0.1.0 (2026-09-09)

First versioned reference release for the SysAdminDoc fork.

- Rewrote the README around package lookup, offline downloads and the fork's dataset snapshot.
- Made removal classifications and missing research explicit. The underlying 5,481 package records and 47 suggestion lists are unchanged.
- Refreshed the existing reference browser with readable risk labels, category navigation and replacement details.
- Repaired the mdBook build configuration, replaced the no-op test script and added checked offline packaging.
- Prevented three capitalization-only ID pairs from overwriting each other's pages on Windows. The package identifiers themselves are unchanged.
- Preserved the original source and all captured browser reviews.

The dataset itself was last changed on 2026-05-14. This version is a presentation and packaging release, not a fresh device-safety review.
