# Privacy

[← Back to the README](../README.md)

> The legal assessment (e.g. a note in your privacy policy) remains the responsibility of the
> site operator. This extension only provides the technical measures.

## What is tracked

The middleware `datamints/analytics/tracking` runs after `typo3/cms-frontend/page-argument-validator`
and before `typo3/cms-frontend/prepare-tsfe-rendering`, i.e. only for resolved pages with valid
arguments. It writes **one row per page view**, but only if

- analytics is enabled for the site,
- **no backend user** is logged in (editors do not distort the numbers),
- the page is not excluded via `excludePageIds` or `excludeDoktypes`.

Errors during tracking are logged and never break the request.

Stored per page view (`tx_analytics_event`): time, site, page ID, language, URL path (without query
string), visitor hash, referrer host and type, device type, browser category, RouteEnhancer
context (plugin namespace + record ID) and the bot flag.

**Not** stored: IP address, full user agent, query parameters, cookies or any other client
identifier. No cookies or local storage are used and no data is sent to third parties.

## Visitor hashes

- **`visitor_hash`** = `sha256(IP + user agent + site + daily salt)`. The daily salt is an HMAC of
  the current date and the `encryptionKey`. The same visitor can therefore only be recognised
  **within one day** (unique visitors, bounce rate, next pages).
- **`stable_visitor_hash`** = `HMAC-SHA256(IP + user agent + site, encryptionKey)`. It is only used
  to tell new from returning visitors. "Returning" means: seen within the last `retentionDays`
  days.

## Deletion

Data is deleted **only when the scheduler task "Analytics: Aggregation" runs**. If the task does not
run, `tx_analytics_event` grows without limit.

| Data | Deleted when … |
|---|---|
| Raw hits (`tx_analytics_event`) | the hit is older than the start of the day *today − `retentionDays`* (UTC). With 30 days and a daily run, raw data is kept for about 31 days at most. |
| Visitor recognition (`tx_analytics_visitor_seen`) | the visitor has **not** been seen for `retentionDays` days (`last_seen_day`). The date moves on with every visit, so a regularly returning visitor keeps their entry. |
| Aggregated statistics (`tx_analytics_summary_*`) | never. They contain no visitor hashes, only daily totals. |
| Search Console data (`tx_analytics_gsc_*`) | never. Aggregated, non-personal data from Google. |

Deletion runs per site based on the current site configuration. Data of a site that was removed
from the configuration is no longer cleaned up automatically.
