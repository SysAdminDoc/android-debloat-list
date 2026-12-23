# Blocked roadmap items

Each entry says what it's waiting on and what I recommend.

- Add source-backed labels to the 3,780 records that still have only an ID.
  Acceptance: WHEN a phone, the app's source code or its store page shows a name for a package, the record SHALL have that name in `label` and where it came from in `label_source`.
  Blocker: 484 labels were added on 2026-12-23 from store pages, Android source code and two Galaxy phones. The rest are mostly system parts from brands without a phone at hand. https://sysapps.bayton.org/ has seen names for up to 1,273 of them, but the site states no license for its data.
  Recommendation: ask the site's owner for permission, because one yes covers more records than any other source and the names come from real devices. If the answer is no, take names from volunteers' phones through the correction form.
- Find out what breaks for the 178 `unsafe` records that still have no warning of their own.
  Acceptance: WHEN an `unsafe` record's notes or a published report say what breaks, the record SHALL say so in `warning` and link the report. Every other `unsafe` record SHALL keep the general warning.
  Blocker: on 2026-12-23, every one of these records was read again, and those whose notes name something that breaks got a warning from them. The notes for the rest only say what the package is, or that it's better to keep it, and no published report turned up. Finding out would mean removing a system part from a real phone.
  Recommendation: don't test these on a phone, because some of these parts can cost someone a factory reset. Add a warning when a report comes in through the correction form or shows up in `scripts/compare_uad.py`. Until then the page tells people to keep the app.
- Suggest an app for the nine replacement lists that are still empty: battery managers, call recorders, cloud services, fitness trackers, messaging, phone locators, FM radios, screen recorders and WebViews. 25 `replace` records point at these lists.
  Acceptance: WHEN an open-source app covers what the built-in one did on an ordinary phone, the list SHALL name it with its limits in `reason` and the day it was checked in `checked`. WHEN none does, the list SHALL stay empty and the page SHALL say that nothing is listed.
  Blocker: no candidate can replace the original without a catch, and `CONTRIBUTING.md` asks for a review before a messaging or cloud app goes in. BCR records calls but needs root or custom firmware. Nextcloud needs a server of your own. The suggested screen recorder was archived in 2024. An FM radio app depends on the phone maker's own driver.
  Recommendation: leave these lists empty. An app that needs root or a server would send most readers down a dead end, and an empty list already says so on its page. Add one when somebody proposes an app they've used on their own phone.
