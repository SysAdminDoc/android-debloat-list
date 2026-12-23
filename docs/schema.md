# Data format

Package records live in five UTF-8 JSON arrays. An ID must be unique across all five files. This fork uses the Android Debloat List format, not the UAD-NG format.

| Field | Type | Meaning |
| --- | --- | --- |
| `id` | string, required | Exact Android package identifier. |
| `description` | string, required | Research notes about the package. |
| `removal` | string, required | One of the four recorded classifications below. |
| `label` | string, optional | Readable English name, on one line. The browser falls back to the ID. |
| `label_source` | string, optional | Where the label was read: a link to the app's source code or store page, or the phone and Android version that showed it. Older labels don't have one. |
| `dependencies` | string array, optional | Packages this record says the app depends on. One that isn't listed has to be explained in the description or warning. |
| `required_by` | string array, optional | Packages this record says depend on the app. |
| `warning` | string, optional | Additional consequences or qualifications. |
| `device_results` | object array, optional | What happened on specific phones. See below. |
| `vulnerabilities` | object array, optional | Published vulnerabilities that name this package. See below. |
| `web` | string array, optional | References and investigation links, one http or https URL each, without spaces or angle brackets. A link in the description or warning is repeated here. |
| `suggestions` | string, optional | Filename without `.json` in `suggestions/`. |
| `tags` | string array, optional | Reserved categories. No tags are currently defined. |
| `suppress` | string, optional | Linter exceptions, currently `LabelSameAsId`. |

The formal schemas are [bloatware_list.json](../schema/bloatware_list.json) and [suggestion_list.json](../schema/suggestion_list.json). Labels are optional in both the data contract and the browser. `php scripts/lint.php` checks every record against these schemas, so a misspelled field name fails.

## One file for other tools

Every release after v0.1.0 also has the whole dataset in one file, so a tool doesn't have to fetch five files from a branch and guess whether they changed.

| Address | Contents |
| --- | --- |
| `releases/latest/download/android-debloat-list.info.json` | A few hundred bytes: version, data date, schema version, license, source projects, and the size and SHA-256 of the data file. |
| `releases/latest/download/android-debloat-list.json` | The same version details, then `packages`, `suggestions` and `translations`. |

Both addresses start with `https://github.com/SysAdminDoc/android-debloat-list/` and always lead to the newest release. For a fixed version, use `releases/download/vX.Y.Z/` and the same filename. Fetch the small file first, compare `version` with what you have, and check the hash after downloading the big one.

`packages` holds the records from all five files with nothing left out. Each record has one extra field, `category`, with the name of the file it came from. `suggestions` maps each list's name to its apps, and `translations` maps each language tag to its file.

`schema_version` is 1. It goes up when a field is removed, renamed or changes meaning. A new optional field doesn't raise it, so ignore fields you don't know.

The five files in the repository keep their names and stay plain arrays.

## Device results

The same package can be harmless on one phone and lock another. Each entry in `device_results` records one report:

| Field | Meaning |
| --- | --- |
| `device` | Phone or tablet, with its model number when known, or the ROM. |
| `os` | Android or ROM version. |
| `action` | `uninstalled` or `disabled`. |
| `outcome` | `works` when no problem was reported, `broken` when a function was lost, `unusable` when the phone couldn't start or be unlocked. |
| `note` | What happened. Required unless the outcome is `works`. |
| `date` | Day of the report, as YYYY-MM-DD. |
| `source` | Link to the report. |

Leave a report out if one of the required parts is unknown, and describe it in `warning` instead. A tool that doesn't know this field can ignore it. The record's `removal` value already takes the results into account.

## Vulnerabilities

An entry in `vulnerabilities` has the CVE number in `id`, what an attacker can do in `effect`, the `affected` versions or phones, and a link to the advisory in `source`. `fixed` holds the version or patch level with the fix. Leave it out when the advisory doesn't name one, and the page will say so.

A vulnerability doesn't change the `removal` value. Don't write that removing an app fixes a flaw unless the advisory says it does.

## Read classifications as research, not instructions

| Stored value | Browser wording | How to read it |
| --- | --- | --- |
| `delete` | Listed for removal | The entry recommends removal. It isn't a guarantee for your device. |
| `replace` | Replacement needed | Check the replacement's required functions before considering a change. |
| `caution` | Caution | Read the notes and investigate dependencies first. |
| `unsafe` | Unsafe to remove | Keep it installed unless you have device-specific evidence and a recovery plan. |

When you add or change a record, pick the level from what fails. If calls or starting the phone depend on the package, it's `unsafe`. Use at least `caution` when removal causes a boot loop or lockout on some phones, or takes away VoLTE, Wi-Fi calling or text messages. `replace` fits when installing another app first is enough, as with most home screens. Say what fails in `warning`, since some tools show nothing else.

Many `unsafe` records have no separate `warning`. `php scripts/dataset_info.php` prints how many, along with the other counts and the data date. For those records the browser supplies a clearly labeled general warning, not invented package-specific findings. Missing dependencies don't mean that an app has none.

## Replacement suggestions

Each file in `suggestions/` is an array. The filename is its suggestion ID.

| Field | Type | Meaning |
| --- | --- | --- |
| `id` | string, required | Suggested app's package identifier. |
| `label` | string, required | Readable app name. |
| `repo` | string, required | Source repository link. |
| `reason` | string, optional | Limitations or reasons for an exception. |
| `source` | string, optional | Store codes: `f` F-Droid, `g` Google Play, `a` Amazon Appstore, `s` Samsung Galaxy Store. |
| `checked` | string, optional | Day someone last confirmed that the project is active and the store codes are right, as YYYY-MM-DD. |

An app can disappear after its `checked` date. A suggestion isn't an endorsement, and nobody has tried these apps on every phone, so look at the project before installing one.

The inherited suggestion criteria are retained in [CONTRIBUTING.md](../CONTRIBUTING.md).

## Translations

The records are in English. A translation goes in its own file under `translations/`, named after the language: `es.json`, `ar.json`, `pt-BR.json`. No translation has been contributed yet.

```json
{
    "name": "Español",
    "packages": [
        {
            "id": "com.android.systemui",
            "label": {
                "english": "System UI",
                "text": "Interfaz del sistema"
            }
        }
    ]
}
```

`name` is what the language calls itself. Add `"direction": "rtl"` for a language written from right to left. An entry can translate `label`, `warning` and `description`, and anything left out stays in English.

`english` is the text you translated, copied from the record. That copy shows when the original has changed since. The linter then names the entry, and the page marks the translation as older and keeps the English open above it. After updating the translation, copy the new English text too.

On a package page, the translation opens by itself if the browser asks for that language, and the English original is one click below. Everyone else sees the English first. The formal schema is [translation.json](../schema/translation.json).
