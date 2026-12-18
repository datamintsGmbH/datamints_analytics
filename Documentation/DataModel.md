# Aggregation & data model

[← Back to the README](../README.md)

## Aggregation

The scheduler task `Datamints\Analytics\Task\AggregationTask` ("Analytics: Aggregation") works on
every site:

1. It determines the days for which raw data still exists and processes them in **ascending
   order**. The order matters for the new/returning distinction. A day is rebuilt until it is
   **final**: 5 hours after its end (UTC), when no engagement beacon can arrive for it any more.
   After that it is rebuilt one last time and then skipped, so a run only processes the last one
   or two days. The task stores per site in the TYPO3 registry (`sys_registry`, namespace
   `datamints_analytics`) up to which day this is done. A failed day and all days after it are
   retried on the next run.
2. For each of these days it deletes the summary rows and rebuilds them from
   `tx_analytics_event`. Running it several times is safe and never counts twice.
3. It deletes expired raw data and `tx_analytics_visitor_seen` entries (see
   [Privacy](Privacy.md#deletion)).

The first run after installing or after an update that adds a statistic processes **all** days for
which raw data still exists, so a new statistic is calculated for the whole retention period;
older days stay empty. To force this manually, delete the `datamints_analytics` entries from
`sys_registry` - also after deleting summary rows by hand or after copying the analytics tables to
another database without (or with a different) `sys_registry`: days the task already considers done
are otherwise not rebuilt.

If a day or a site fails (e.g. a database error), the task logs the error and continues with the
next day and site. Expired raw data is deleted for every site in any case. The task then reports
the failure to the scheduler.

Engagement values reach `tx_analytics_event` through the beacon endpoint; the aggregation then
reads them like all other columns:

- `beacon_matched` = 1 as soon as a beacon was matched to the page view (with the engagement
  module, the events module or both). This defines **measured visitors** (`measured_visitors`:
  unique visitors with at least one matched beacon), the base of all event shares.
- `engaged_ms` and `max_scroll` are only written if the engagement module is enabled; `NULL` = not
  measured, `0` = measured as 0. Engaged views, active time, scroll depth and the measured bounce
  rate are based on `engaged_ms IS NOT NULL`.

The median of the active time is calculated in PHP per page and day. `engaged_ms_sum` is a
`bigint`.

## Tables

| Table | Contents |
|---|---|
| `tx_analytics_event` | Raw data, one row per page view (deleted after `retentionDays`) |
| `tx_analytics_custom_event` | Raw data of custom events (optional engagement tracking), one row per event with a reference to the page view (deleted after `retentionDays`) |
| `tx_analytics_summary_site` | Page views and unique visitors per day and site, plus measured visitors, engaged views and visitors with an event |
| `tx_analytics_summary_page` | Page views and unique visitors per day, page, language and RouteEnhancer context (with the most frequent URL path `url_path` of the row), plus engagement: engaged views, active time (sum, median), scroll steps 25/50/75/100 and measured visitors |
| `tx_analytics_summary_custom_event` | Custom events per day, page, category and name: hits and unique visitors |
| `tx_analytics_summary_referrer` | Hits per referrer type and host |
| `tx_analytics_summary_device` | Hits per device type (`desktop`, `mobile`, `tablet`) |
| `tx_analytics_summary_browser` | Hits per browser category |
| `tx_analytics_summary_language` | Hits per language |
| `tx_analytics_summary_traffic` | Hits split into bots and humans |
| `tx_analytics_summary_bounce` | Entries ("sessions") and bounces per entry page, plus the measured subset and bounces that were nevertheless engaged ("read") |
| `tx_analytics_summary_visitor_type` | New and returning visitors |
| `tx_analytics_summary_transition` | Page transitions (from page → to page) |
| `tx_analytics_visitor_seen` | First and last day seen per `stable_visitor_hash` (deleted when the visitor has not returned for `retentionDays` days) |
| `tx_analytics_gsc_site` | GSC: clicks, impressions, position per day, site and device |
| `tx_analytics_gsc_page` | GSC: clicks, impressions, position per day and page |
| `tx_analytics_gsc_query` | GSC: search queries per day and page (`page_id = 0`: queries of the whole site) |
| `tx_analytics_gsc_url_map` | GSC: cache of the URL → page mapping |
| `tx_analytics_gsc_import_state` | GSC: backfill progress per site |

The GSC tables are not affected by `retentionDays`. They grow by the imported days (backfill:
at most 16 months back).
