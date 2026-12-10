# Installation

[← Back to the README](../README.md)

## Requirements

- TYPO3 14.1 or later with the system extensions `backend`, `dashboard` and `scheduler`
- PHP 8.2 or later; `ext-openssl` if you want to use the [Google Search Console](SearchConsole.md) import
- `$GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey']` must be set – the salt for the visitor
  hashes is derived from it (see [Privacy](Privacy.md))

## 1. Install the extension

**Composer mode** (recommended):

```bash
composer require datamints/analytics
```

If the package is not available from Packagist in your setup, add the GitHub repository first:

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/datamintsGmbH/datamints_analytics.git" }
]
```

**Classic mode**: install `datamints_analytics` from the TYPO3 Extension Repository (TER) in the
*Admin Tools > Extensions* module.

## 2. Create the database tables

```bash
vendor/bin/typo3 extension:setup
```

or *Admin Tools > Maintenance > Analyze Database Structure*.

> **Upgrade note (engagement and events):** the database compare adds the columns `engaged_ms`,
> `max_scroll`, `beacon_matched` and the index `match_lookup` to `tx_analytics_event`, the largest
> table of the extension. On large installations run it in a maintenance window.

> **Upgrade note (indexes):** the database compare adds indexes to the summary and Search Console
> tables, so that the backend stays fast with a lot of data (measured with one year of data for
> 2,000 pages: page views in the module 0.1 s instead of up to 5 s, dashboard 0.2 s instead of
> 4 s). The backend works without them, but slowly on large sites. Adding them to tables with
> millions of rows takes up to a few minutes.

## 3. Enable tracking per site

Tracking is **off by default** for every site. Enable it in `config/sites/<site>/config.yaml`:

```yaml
analytics:
  enabled: true
```

All options are described in [Configuration](Configuration.md).

## 4. Create the scheduler tasks

In *Administration > Scheduler* create:

| Task | Recommended interval | Purpose |
|---|---|---|
| **Analytics: Aggregation** | daily, at night | Condenses the raw hits into daily statistics and deletes expired raw data. **Required** – the module and the widgets only read aggregated data. |
| **Analytics: Google Search Console Sync** | daily | Only if you use the [Search Console import](SearchConsole.md). |

> Make sure the scheduler itself runs (`vendor/bin/typo3 scheduler:run` via cron). The aggregation
> is idempotent: running it more than once a day does no harm.

## 5. Check the result

Open a few frontend pages **without** being logged in to the backend (backend users are not
counted), run the aggregation task manually and open *Content > Analytics*.

Testing with `curl`? Pass a browser user agent (`curl -A "Mozilla/5.0 …"`), otherwise the request
is correctly classified as a bot.

## 6. Optional: enable engagement and events

For time on page, scroll depth and custom events, add the set as a dependency of your site in
`config/sites/<site>/config.yaml`:

```yaml
dependencies:
  - datamints/analytics
```

Then configure it in `config/sites/<site>/settings.yaml` or in the *Sites > Settings* module
(see [Configuration](Configuration.md#engagement-and-events)); the feature is **off** until
`analytics.engagement.enabled` is set. Also run the core scheduler task *Caching framework
garbage collection* so the rate limiter cache is cleaned up, and read
[Privacy](Privacy.md#optional-engagement-and-event-tracking) first.

After enabling or disabling the feature, **flush the page cache** – the script tag is cached with
the page. Behind a reverse proxy with TLS termination, configure `reverseProxyIP` and
`reverseProxySSL`, otherwise beacons are dropped (see
[Configuration](Configuration.md#operating-notes)).
