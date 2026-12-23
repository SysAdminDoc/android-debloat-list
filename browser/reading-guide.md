# How to read an entry

Use the full package ID to identify an app. Its display name may vary by language or device. This reference falls back to the ID when a label hasn't been recorded.

Some recorded IDs differ only by capitalization. They're kept as separate entries. Their page filenames include a short suffix so that Windows can store both, and the package IDs you see are unchanged.

## Classifications

| Label | Stored value | Meaning |
| --- | --- | --- |
| Listed for removal | `delete` | The entry recommends removal. Check whether that recommendation fits your device. |
| Replacement needed | `replace` | Review the functions you'll need to replace. A matching suggestion may not exist. |
| Caution | `caution` | Investigate the notes and device-specific dependencies before changing anything. |
| Unsafe to remove | `unsafe` | Keep the package installed unless you have specific evidence and a recovery plan. |

These are recorded assessments, not results from a test on your phone.

## Recorded facts and general guidance

A package page separates **Recorded notes** from the general risk message shown above them. If an entry has a warning, it's shown under **Recorded warning**.

This edition has {{MISSING_LABELS}} records without a readable label. There are {{UNSAFE_WITHOUT_WARNING}} unsafe records without a separate warning and {{EMPTY_DESCRIPTIONS}} records with an empty description. Those gaps remain visible, and the reference doesn't fill them with guesses.

Dependencies appear when either package's record names the other. An absent list doesn't prove that other apps are independent of this package. A dependency not found in the dataset is shown as text, not a broken link.

## What the evidence line means

Every package page has an evidence line below the risk message.

- **Device results** come from a named phone or ROM. Each one says what was done, what happened and where it was reported. It speaks for that phone and that version only.
- **Reference links only** means the record cites something, such as a store page or an app analysis. Nobody's phone is on record. If the only links are security advisories, the line says that they back the published vulnerabilities and not the notes.
- **No device result and no reference link** means the notes are all there is. That's the case for {{WITHOUT_SOURCE}} of the {{PACKAGES}} records. For {{ONLY_NAME_SOURCED}} of those, the page does say where the app's name was read, but that source doesn't back the notes.

## Undo a change

Work this out before you touch a package. Turn on USB debugging first, connect the phone to your computer once so it's trusted, and leave debugging on. A phone that won't unlock can't switch it on later.

Disabling an app stops it and keeps its data. Uninstalling it for your user deletes its data too, but the phone keeps its built-in copy. You can undo either one from a computer:

| Change | Command | Undo it with |
| --- | --- | --- |
| Disable | `adb shell pm disable-user --user 0 PACKAGE` | `adb shell pm enable --user 0 PACKAGE` |
| Uninstall for your user | `adb shell pm uninstall --user 0 PACKAGE` | `adb shell cmd package install-existing --user 0 PACKAGE` |

Restart the phone afterward. In several reports the problem only went away after a reboot. If ADB can't reach the phone anymore, a factory reset from recovery mode brings built-in apps back, and it erases everything else.

**Android 17 blocks the uninstall command for built-in apps** unless it runs as root. You'll see this:

```text
Failure [only root can delete system app for a particular user]
```

Disable the package instead. Some phones refuse that as well. A Xiaomi 17 Ultra on HyperOS 4 answers `Cannot disable system packages.` ([UAD-NG issue 1436](https://github.com/Universal-Debloater-Alliance/universal-android-debloater-next-generation/issues/1436)). On a phone like that, an entry marked "Listed for removal" may not be something you can act on.

A system update can bring a package back or turn it on again, so check your changes after each update.

## Replacement notes

A replacement list may be empty. Each listed app shows its known limits and the day its availability was last checked. An app can disappear after that date, so look at the project before you install it. Being listed isn't an endorsement.

## External links

Recorded references open their source websites. **Open in App Manager** hands the package ID to a compatible app if one is installed on the device. The reference itself has no device permissions.

Browsing works without JavaScript. Search and the [list checker](check-list.md) need it, and both run inside the page. Nothing is uploaded by this reference. External links require a connection and are governed by the destination's own behavior.

## Contribute evidence

Report the exact package ID, your phone model, its Android or ROM version, and what you observed. Separate direct observations from assumptions. Don't include account data, serial numbers or private logs.

[Report a wrong record](https://github.com/SysAdminDoc/android-debloat-list/issues/new?template=request_change.yml) in this fork, or read the [upstream project](https://github.com/MuntashirAkon/android-debloat-list) when contributing upstream.
