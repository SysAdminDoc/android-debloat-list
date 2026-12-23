# Contributing

This is the SysAdminDoc fork of [Android Debloat List](https://github.com/MuntashirAkon/android-debloat-list). Use [the correction form](https://github.com/SysAdminDoc/android-debloat-list/issues/new?template=request_change.yml) to report a wrong record, or pick another form from [the full list](https://github.com/SysAdminDoc/android-debloat-list/issues/new/choose). To contribute to the original project, use its own issue tracker.

Read the [data format](docs/schema.md) before editing. Minor wording fixes still need to preserve the record's meaning. New packages and changed removal assessments need supporting evidence.

## Add or correct a package

List only packages that a phone maker, carrier or ROM installs. An app that people choose and install themselves doesn't belong here, because tools can remove everything marked `delete`. If a popular app is preinstalled somewhere, name that phone, maker or carrier and link the source.

Use the exact package ID. Include the device model and ROM version, the package's observed purpose, and sources that support the proposed change. Keep personal identifiers and private account data out of reports.

Choose the existing category that fits: `aosp.json`, `carrier.json`, `google.json`, `misc.json` or `oem.json`. Keep new entries in ID order and don't duplicate an ID across files. Some older imports aren't sorted; don't reorder unrelated records.

Add a readable label when known, and say where you read it in `label_source`. The name your phone shows under Settings > Apps is a good source. If the original isn't in Latin script, use its English name. When a report names the phone, its Android or ROM version, what was done and what happened, record it under [`device_results`](docs/schema.md#device-results). For an unsafe classification, include a warning that explains the consequence when you have evidence. Don't invent details to fill an empty field. Many records still have no label or warning, and the reference says so.

Run the local linter and tests described in [Build and verify](docs/development.md). Structural checks don't replace a device-specific investigation.

## Translate

Labels, warnings and descriptions can be translated into any language. Start with the warnings on `unsafe` and `caution` records, because those matter most to someone who can't read the English. [Translations](docs/schema.md#translations) describes the file. Translate only what you understand well. A warning that says something slightly different is worse than one left in English.

## Replacement suggestions

The filename in `suggestions/` is the suggestion ID. A category can be referenced by several packages, so keep it short and relevant. Use ASCII names without spaces. Make a separate proposal for each suggested app and explain why it improves the existing choice.

The upstream criteria remain:

- Prefer an existing suggestion if it already offers comparable or better functions. Keep the number of alternatives small.
- The source and software must be free/libre and open source under an OSI-approved license. Non-free assets need an explanation in `reason`.
- Check whether the interface and required functions can replace the original app. Explain important gaps in `reason`.
- Make sure the project is active and the app is really in the stores you name, then put that day in `checked`.
- Crucial apps, including messaging and password tools, require review evidence. If an unaudited alternative is listed, its `reason` needs an appropriate warning.
- Suggested apps shouldn't include trackers. Any justified exception needs a warning, and optional crash reporting should be off by default.
- Inclusion isn't an endorsement or certification. Suggested apps must not advertise their inclusion in this list; those entries will be removed.

The upstream contribution policy specifically requires formal review for `app_stores`, `email_clients` and `vpn_services`. Don't claim a suggestion passed that review unless you can link to the evidence.
