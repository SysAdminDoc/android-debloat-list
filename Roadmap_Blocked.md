# Blocked roadmap items

Each entry says what it's waiting on and what I recommend.

- Add source-backed labels to the 3,778 records that still have only an ID.
  Acceptance: WHEN a phone, the app's source code or its store page shows a name for a package, the record SHALL have that name in `label` and where it came from in `label_source`.
  Blocker: 484 labels were added on 2026-12-23 from store pages, Android source code and two Galaxy phones. The rest are mostly system parts from brands without a phone at hand. https://sysapps.bayton.org/ has seen names for up to 1,273 of them, but the site states no licence for its data.
  Recommendation: ask the site's owner for permission, because one yes covers more records than any other source and the names come from real devices. If the answer is no, take names from volunteers' phones through the correction form.
- Find out what breaks for the 218 `unsafe` records that still have no warning of their own.
  Acceptance: WHEN an `unsafe` record's notes or a published report say what breaks, the record SHALL say so in `warning` and link the report. Every other `unsafe` record SHALL keep the general warning.
  Blocker: every record whose notes or a public report describe a failure got its warning on 2026-12-23. For the rest, nobody has published one. Finding out would mean removing a system part from a real phone.
  Recommendation: don't test these on a phone, because some of these parts can cost someone a factory reset. Add a warning when a report comes in through the correction form or shows up in `scripts/compare_uad.py`. Until then the page tells people to keep the app.
