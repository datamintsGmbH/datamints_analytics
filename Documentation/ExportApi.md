# Export API

[← Back to the README](../README.md)

The export API delivers the **aggregated daily figures** of a site as JSON, for example for a
reporting tool or a dashboard outside TYPO3. It is **optional and off by default**: as long as
nobody enables it for a site, the endpoint does not exist and its URL behaves like any unknown
page (404).

The API only delivers aggregated daily totals. It never delivers raw hits, visitor hashes or IP
addresses (see [Privacy](Privacy.md#export-api)).

## Enabling, changing the token, switching off

Everything is done by **administrators** in the backend module **Content > Analytics**, view
**Export API** (the view is not visible to other users). Each site is managed separately.

- **Aktivieren** (enable) generates a token and switches the API on for this site. The token is
  **shown once**. Copy it immediately: only a hash (SHA-256) is stored, the token cannot be
  displayed again. Enabling is refused if the API is already active.
- **Neues Token erzeugen** (new token) replaces the token; the old one stops working
  immediately. The action only applies to the state shown on the page: if the access was changed
  in the meantime (second tab, reloaded form), it is refused and you have to reload the page.
- **Deaktivieren** (deactivate) switches the API off and invalidates the token. The URL is
  answered with 404 again.
- **IP list** (optional): comma-separated IP addresses or CIDR ranges that may call the API.
  Empty means all addresses.

The page also shows the endpoint URL, the creation date and user, and the time and IP of the
last successful call.

### Command line

```bash
vendor/bin/typo3 analytics:api:status [<site>]    # off / on since … / last access, per site
vendor/bin/typo3 analytics:api:disable [<site>]   # switch off and invalidate the token
```

Without a site identifier, `analytics:api:disable` switches the API off for **all known sites**,
which makes it a quick emergency switch. There is deliberately no CLI command to enable the API
or to create a token. The status command never prints the token hash.

## Calling the API

```bash
curl -H "Authorization: Bearer <token>" \
  "https://www.example.com/_analytics/api/v1/days?from=2026-12-01&to=2026-12-07"
```

- Endpoint: `<site base>/_analytics/api/v1/days`. If the site base has a path (e.g. `/de/`), the
  endpoint is below it. The exact URL is shown in the backend view.
- Method: `GET` only.
- Authentication: header `Authorization: Bearer <token>`. A token in the query string is
  **ignored** (and therefore leads to 401).
- `from`, `to`: dates in the format `YYYY-MM-DD`, both required, `from` <= `to`, at most
  **31 days** per call. Days are **UTC** days, exactly as aggregated.
- HTTPS is required (exception: TYPO3 Development context). If a valid token is sent over plain HTTP, the request is still rejected with 403 and a warning is logged (without the token); rotate that token.
- **Never put the token in the query string.** Web servers, proxies and CDNs log query
  strings; the token would end up in plain text in access logs. The API ignores it there anyway.
- The response contains **every visited page per day**. On large sites with many pages (or many
  detail records) a 31-day request can become very large and slow; request **shorter ranges**
  (for example 7 days) and page through them.

The response carries `Cache-Control: no-store` and `X-Robots-Tag: noindex`.

## Response

```json
{
  "api_version": 1,
  "site": "main",
  "base": "https://www.example.com/",
  "data_since": "2026-11-20",
  "aggregated_until": "2026-12-06",
  "retention_days": 30,
  "days": [
    {
      "day": "2026-12-01",
      "site": { "pageviews": 1200, "unique_visitors": 640, "entries": 610, "bounces": 280 },
      "pages": [
        {
          "url": "https://www.example.com/products",
          "page_id": 12,
          "language": 0,
          "content": null,
          "title": "Products",
          "pageviews": 300,
          "unique_visitors": 210
        }
      ],
      "entry_pages": [
        { "page_id": 12, "url": "https://www.example.com/products", "entries": 90, "bounces": 40 }
      ],
      "channels": { "direct": 400, "search": 500, "social": 100, "external": 150, "ai": 50 }
    }
  ]
}
```

| Field | Meaning |
|---|---|
| `api_version` | Version of the format (`1`). |
| `site`, `base` | Site identifier and site base URL. |
| `data_since` | First day with aggregated data of this site, `null` if there is none yet. |
| `aggregated_until` | Last completely aggregated day, `null` if none yet. |
| `retention_days` | The configured `retentionDays`. |
| `days` | One entry per day, ascending. |

`data_since` and `aggregated_until` limit what can be delivered: **days outside this range are
never delivered**, even if they are inside the requested range. A request completely outside the
range (or a site without aggregated data) returns `days: []`. `aggregated_until` stops at a day
that could not be aggregated (a "stuck" day), so later days are not delivered until the
aggregation has caught up.

Per day:

- `site`: `pageviews`, `unique_visitors`, and `entries` / `bounces` (sessions that started on a
  page and sessions that left after a single page; sums of `entry_pages`).
- `pages`: pageviews and unique visitors per page, language and, for RouteEnhancer detail pages
  (news, products …), per record (`content` with `namespace` and `identifier`; otherwise
  `null`). `title` is the page title or the record title. Sorted by page views, descending.
- `entry_pages`: entries and bounces per entry page.
- `channels`: page views by referrer type: `direct`, `search`, `social`, `external` and `ai`
  (AI assistants, see [Referrer types](#referrer-type-ai-assistant)). Internal referrers and
  bots are not part of the channels.

### Limitation: entry pages

`entries` and `bounces` are stored **per page in the default language** only. Entries on
translated pages and on detail records are counted to the page they belong to, so
`entry_pages[].url` is always the default-language URL of the page (language `0`), and there are
no entry figures per translation or per record.

### When `url` is `null`

- For a page row, `url` is the URL path recorded for that day. If it is not available, it is
  generated from the page with TYPO3's router. For detail records without a recorded path no
  URL is generated: `url` is `null`.
- `url` is `null` as well if the page has been deleted since, or if the router cannot generate
  a URL for it. `title` is `null` for deleted pages.

Rows with a recorded URL path: see the [upgrade wizards](#upgrade-wizards) for days that were
aggregated before this extension version.

## Error responses

All errors are JSON: `{"error": "…"}`.

| Status | Reason |
|---|---|
| 400 | `from` / `to` missing, wrong format, `from` after `to`, or more than 31 days. |
| 401 | Token missing or wrong (header `WWW-Authenticate: Bearer`). A token in the query string is ignored. |
| 403 | The request does not use HTTPS (except in TYPO3 Development context), or the client IP is not in the IP list. |
| 405 | Method other than `GET` (header `Allow: GET`). |
| 429 | Too many failed attempts (locked) or too many calls (header `Retry-After` in seconds). |
| 500 | The export failed internally (details in the TYPO3 log). Body: `{"error": "Internal error"}`. |

When the API is off for the site, the URL is not answered by the API at all (normal 404).

## Security model

- **Off by default** per site, switched on explicitly by an administrator.
- The token is random, shown **once** and stored only as a SHA-256 hash; it is compared in
  constant time. It is never logged and never accepted in the URL.
- **Rate limits**: after **10 failed attempts per IP and site within an hour** the IP is locked
  for the rest of the hour (429 with `Retry-After`); the limiter stores a hash of the IP, not
  the IP. In addition, a site accepts **120 successful calls per hour** (429).
  Requests with a valid token but invalid dates still count towards the 120 calls.
- **HTTPS only** (TYPO3 Development context excepted).
- Optional **IP allow list** per site.
- **Failed attempts are logged** as warnings with site, IP and reason (`missing token`,
  `invalid token`, `ip not allowed`, `locked`), never with the token.
- Changing the token or switching the API off takes effect immediately, from the backend or the
  command line.

## Reverse proxy, CDN and the Authorization header

HTTPS detection, the client IP, the IP list and the lock key all use what TYPO3 knows about the
request. Behind a reverse proxy, load balancer or CDN that terminates TLS you therefore have to
configure `$GLOBALS['TYPO3_CONF_VARS']['SYS']['reverseProxyIP']` and `reverseProxySSL` (and
`reverseProxyHeaderMultiValue` if needed). Without that, every call is answered with 403 (TYPO3
sees `http`), or all callers share the proxy's IP, so one client can lock out all others and an
IP list is useless.

Some Apache / PHP-FPM setups drop the `Authorization` header before it reaches PHP. The
middleware also reads `HTTP_AUTHORIZATION` and `REDIRECT_HTTP_AUTHORIZATION`, but the header has
to be passed through by the web server, for example in Apache:

```apache
SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1
```

If you always get 401 with a correct token, check this first. Also make sure the proxy or CDN
does not cache the endpoint and passes the header on.

## Referrer type "AI assistant"

Visits that come from AI assistants are reported as their own referrer type `ai` (shown as
"KI-Assistent" in the backend, and as channel `ai` in the API) instead of `external`.

- Matched hosts: `chatgpt.com`, `chat.openai.com`, `perplexity.ai`, `copilot.microsoft.com`,
  `gemini.google.com`, `claude.ai`, `you.com`, `chat.mistral.ai`, `deepseek.com`, `meta.ai`,
  `poe.com`.
- A host matches if it equals one of these or is a **subdomain** (host suffix), e.g.
  `www.perplexity.ai`.
- The check runs **before** the search engines, so `gemini.google.com` counts as `ai`, not as
  `search`.
- **Fallback**: if there is no referrer (many assistants strip it) and the URL has
  `?utm_source=<host>` with one of the hosts above (e.g. `utm_source=chatgpt.com`), the visit
  is counted as `ai`. A referrer, if present, always wins.
- `utm_source` can be set by **anyone** who builds a link. Attribution to `ai` via `utm_source`
  is therefore a hint, not proof.

## Upgrade wizards

After updating, run the upgrade wizards (*Admin Tools > Upgrade > Upgrade Wizard* or
`vendor/bin/typo3 upgrade:run`):

| Wizard | Effect |
|---|---|
| `datamintsAnalytics_aiReferrer` | Reclassifies existing referrers of AI assistants from `external` to `ai` in the raw events and the referrer summary. |
| `datamintsAnalytics_summaryUrlPath` | Fills the new URL path of the daily page rows. Only possible for days whose raw data still exists (within `retentionDays`); older rows keep an empty path and get their URL from the router. |

The AI wizard only changes rows classified `external`. Historic rows that were classified
`search` (for example `gemini.google.com`, which the former `google.` search match caught) are
**not** changed and stay in `search`.

Note on social referrers: `t.co` and `x.com` are now matched as exact hosts (or subdomains)
instead of by substring. Hosts that only contained these strings are no longer `social`, so
social and external trends can show a step from the update date on.

Neither wizard re-aggregates anything. Existing daily figures are only reclassified or
supplemented, not recalculated.
