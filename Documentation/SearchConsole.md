# Google Search Console

[← Back to the README](../README.md)

Optionally, the extension imports the data of the Google Search Console (GSC) and shows it next to
its own numbers: per page in the Analytics module (clicks, impressions, CTR, position, top queries,
GSC clicks vs. organic page views) and in three dashboard widgets.

![Search Console section in the Analytics module](Images/module-search-console.png)

The connection uses a **Google service account** with read access. No additional Composer library
is needed: the authentication (RS256-signed JWT) and the API calls only use `ext-openssl` and the
HTTP client of the TYPO3 core.

## Overview

```
Google Cloud project ──► Search Console API enabled
        │
        └─► Service account ──► JSON key file on your server ──► extension configuration
                  │
                  └─► added as user in the Search Console property ◄── site configuration
```

You need access to a Google Cloud project and **owner** rights in the Search Console property
(only owners can add users).

## Setup

### 1. Enable the Search Console API

Open the [Google Cloud console](https://console.cloud.google.com/), select an existing project or
create a new one, then go to *APIs & Services > Library*, search for **Google Search Console API**
and click *Enable*.

### 2. Create a service account

*IAM & Admin > Service Accounts > Create service account*. A name like `typo3-analytics` is
enough. Project roles are **not** needed – access is granted in the Search Console only.

### 3. Create a JSON key

Open the service account, *Keys > Add key > Create new key > JSON*. The browser downloads a file
like `my-project-1a2b3c4d5e6f.json`.

Put it on the server **outside the web root**, e.g. `/var/www/shared/gsc-service-account.json`:

- The file contains a private key: never commit it to the Git repository.
- Make it readable for the PHP user only (`chmod 600`).
- In Deployer setups, put it into `shared/` (or `shared_files`) so it survives deployments.

### 4. Grant the service account access to the property

Open the [Search Console](https://search.google.com/search-console), select the property,
*Settings > Users and permissions > Add user*. Enter the e-mail address of the service account
(`…@….iam.gserviceaccount.com`, also found as `client_email` in the JSON file) and choose the
permission **Restricted** – read access is sufficient.

### 5. Configure the key file

Set `searchConsoleServiceAccountKeyFile` in the extension configuration, e.g. in
`config/system/additional.php`:

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['datamints_analytics']['searchConsoleServiceAccountKeyFile']
    = '/var/www/shared/gsc-service-account.json';
```

### 6. Configure the property per site

In `config/sites/<site>/config.yaml`. The value must match the property identifier in the Search
Console exactly:

```yaml
analytics:
  enabled: true
  searchConsole:
    # domain property:
    property: 'sc-domain:example.com'
    # or URL prefix property (with trailing slash):
    # property: 'https://www.example.com/'
```

Sites without `searchConsole.property` are skipped by the import.

### 7. Load historical data once

Google keeps up to 16 months of data:

```bash
vendor/bin/typo3 analytics:gsc:import --backfill
```

The backfill works month by month and stores its progress after every month
(`tx_analytics_gsc_import_state`). If it is interrupted, the next call continues with the last
completed month.

### 8. Create the scheduler task

Create the task **"Analytics: Google Search Console Sync"**, e.g. daily. It re-imports the
**last 7 days** each time, because Google still adds and corrects values of the last 2–3 days.
A day is always replaced completely, so repeated imports never count twice.

## Command line

```bash
# last 7 days for all sites with a property (like the scheduler task)
vendor/bin/typo3 analytics:gsc:import
# historical data (up to 16 months), resumable
vendor/bin/typo3 analytics:gsc:import --backfill
# one site only
vendor/bin/typo3 analytics:gsc:import --site=main
```

An error for one site (network, HTTP 403, invalid key) does not stop the import for the other
sites. It is written to the TYPO3 log and the command ends with exit code 1.

## How the data is matched to pages

- For each period, four requests go to the Search Analytics API: site totals per device, totals
  per page, queries per page and the queries of the whole site (each paginated until all rows are
  loaded). Site and page totals are requested separately on purpose: Google filters rare queries
  for privacy reasons, so a sum over the queries would be too low.
- The URLs returned by Google are mapped to page IDs (and RouteEnhancer records, if any) by the
  **TYPO3 router**, not by comparing slugs. The result is cached in `tx_analytics_gsc_url_map`.
  URLs without a matching page are checked again on every import.
- The average position is weighted by impressions.
- The GSC tables are not affected by `retentionDays`: they only contain aggregated, non-personal
  data.

## Troubleshooting

| Message in the TYPO3 log | Cause |
|---|---|
| `… key file "…" is not readable` | Wrong path, or the file is not readable for the PHP user |
| `… missing required fields (client_email, private_key, token_uri)` | Not a service account key file (e.g. an OAuth client file) |
| `Google token endpoint did not return an access_token` | Key revoked or deleted, or the server time is far off |
| HTTP 403 from `searchAnalytics/query` | Service account not added to the property, API not enabled in the Cloud project, or `property` does not match the identifier in the Search Console |

No data for the last days although the import ran? Google's data lags 2–3 days behind.
