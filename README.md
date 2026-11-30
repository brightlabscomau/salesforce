# Salesforce

Sync Salesforce data.

## Requirements

This plugin requires Craft CMS 5.0 or later, and PHP 8.1 or later.

## Installation

You can install this plugin from the Plugin Store or with Composer.

#### From the Plugin Store

Go to the Plugin Store in your project’s Control Panel and search for “Salesforce”. Then press “Install”.

#### With Composer

Open your terminal and run the following commands:

```bash
# go to the project directory
cd /path/to/my-project.test

# tell Composer to load the plugin
composer require bright-labs/craft-salesforce

# tell Craft to install the plugin
./craft plugin/install salesforce
```

## Assignment search history

Searches made through the public assignments listing are logged and shown under **Salesforce → Search history** in the control panel, with date filtering and the most searched keywords, sectors, countries and types.

- Pagination requests, empty searches and repeats of the same search from the same visitor within five minutes are not logged. Sort order is ignored.
- No visitor data is stored. The visitor's IP address and user agent are only used in a hashed cache key for five minutes to skip repeats.
- Searches are kept for 30 days. Older searches are deleted when Craft runs garbage collection, so run `php craft gc` on a daily cron if they need removing promptly. The screen never shows searches older than 30 days.
- Non-admin users need the **View assignment search history** permission (under Salesforce in user and group permissions).
