# Release Notes for Salesforce

## 2.1.0
- Added an assignment search history screen under Salesforce → Search history, with date filtering and top keywords, sectors, countries and types.
- Public assignment searches are now logged, skipping pagination, empty searches and repeats from the same visitor within five minutes. No visitor data is stored.
- Searches older than 30 days are deleted during garbage collection.
- Added the “View assignment search history” user permission.
- Fixed the Assignments and Logs index pages using the `elementInstance` variable, which Craft 5 no longer provides. The pages errored with dev mode on and had blank element type labels with it off.

## 1.0.0
- Initial release
