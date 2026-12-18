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

Without the optional engagement script this is all that is stored. With it, a few more fields
are added, see [Optional engagement and event tracking](#optional-engagement-and-event-tracking).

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

## Export API

The optional [export API](ExportApi.md) (off by default, enabled per site by an administrator)
delivers only the **aggregated daily figures** (the `tx_analytics_summary_*` data): page views,
visitors, entries, bounces and referrer channels per day and page. It delivers no raw hits, no
visitor hashes and no IP addresses. The token is stored only as a hash. For protection against
guessing, failed attempts are logged (site, IP, reason, never the token) and the rate limiter
keeps a hash of the caller's IP for one hour. The IP and time of the last successful call are
stored with the access entry and shown to administrators.

## Optional engagement and event tracking

Time on page, scroll depth and custom events are **off by default**. They are switched on per site
with the site set (see [Configuration](Configuration.md#engagement-and-events)) and need a small
client script. Everything above about the server-side tracking stays true; the following applies
in addition.

### Additionally stored fields

| Field | Meaning |
|---|---|
| `engaged_ms` (`tx_analytics_event`) | Active time on the page in milliseconds: only while the tab is visible, at most 4 hours and never more than the time since the page was loaded. `NULL` = no measurement (no consent, no script, no beacon, or module `engagement` off). |
| `max_scroll` (`tx_analytics_event`) | Deepest scroll step reached: 25, 50, 75 or 100 (percent of the page height). `NULL` = no measurement. |
| `beacon_matched` (`tx_analytics_event`) | 1 if a beacon was matched to the page view (the visit counts as measured), otherwise 0. |
| `category`, `name` (`tx_analytics_custom_event`) | Custom events, only slugs `[a-z0-9-]` up to 40 characters, with a reference to the page view row and the time. |

The values are attached to the page view row that was already written by the server. The endpoint
never creates page views. Custom events contain no free text and no personal data as long as you
do not put any into the names (the format makes this hard, but choose names accordingly).

### Nothing on the device

The script uses **no cookies, no local storage, no session storage and no fingerprinting**. It
keeps its values in memory for the lifetime of the page and sends them with the browser beacon
(`navigator.sendBeacon`, fallback `fetch` with `keepalive`) when the page is hidden or left. No
data is sent to third parties; the endpoint is `POST <site base>/_analytics/collect` on your own
domain.

### Measurement only after consent

In **every** consent mode except `none` (which declares consent as not required) the script measures nothing before consent has been given. Withdrawing consent stops the measurement, removes the scroll
markers, discards values collected so far and calls the `onStop` callbacks of custom modules. The
modes and how the script tag is held back are described in
[Configuration](Configuration.md#consent-modes).

### Recommendation: consent and section 25 TDDDG

Whether a consent is required depends on the legal assessment. The server-side page view counting
stores and reads nothing on the device. The engagement script, however, is client-side code that
**reads information from the end device** (visibility, scroll position) and is loaded as an extra
script; many operators treat this as access within the meaning of section 25 TDDDG and therefore
require consent. The conservative recommendation is: **use a consent mode other than `none`** and
put the script in the "statistics" category of your consent tool. Mode `none` is only for cases
where you have concluded that no consent is needed. This is not legal advice.

### Threat model (short version)

Whether a request really comes from the site cannot be proven: any client can imitate the beacon,
and a secret in public JavaScript would not be one. The design goal is therefore that **a forged
request cannot do anything a normal visitor could not do either**.

| Attack | Defence |
|---|---|
| Creating page views through the endpoint | Impossible. The endpoint only enriches existing page views and drops everything without a match. |
| Manipulating other visitors' page views | The match uses the visitor hash computed on the server from the sender's IP and user agent, never a value from the payload. Only one's own, recently created page views can be hit (matching window: load time ± 10 s). |
| Foreign website makes visitors' browsers send beacons | The `Origin` (or `Referer`) must match host **and port** of the site; requests with neither header are rejected; if `Sec-Fetch-Site` is present it must be `same-origin`. |
| Flooding the statistics with made-up events | Slug format, at most 20 events per page view, at most `maxEventTypesPerDay` different events per site and day. |
| Load or database flooding | Body at most 4 KB, clamped values, two rate limits that are checked before any database access (30 beacons/min per site and visitor hash, 300/min per site and keyed hash of the IP; no raw IP is stored, the counters live in the cache `datamints_analytics_ratelimit` for 120 seconds). |
| XSS through event names in the backend | Only `[a-z0-9-]` is stored, the output is escaped as well. |
| Probing the system | The answer is always `204`, errors only appear in the log. |

Not covered on purpose: someone who generates many real page views (many IPs or user agents) can
distort the statistics. That was already possible with server-side counting; the endpoint does not
add to it.

### Deletion

`tx_analytics_custom_event` and the engagement columns of `tx_analytics_event` are deleted with the
raw data after `retentionDays`. Aggregated engagement and event statistics contain no visitor
hashes and are kept like the other summaries.
