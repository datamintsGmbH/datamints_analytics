# Cookieless Request Analytics for TYPO3

[![TYPO3 14](https://img.shields.io/badge/TYPO3-14-orange.svg)](https://get.typo3.org/version/14)
[![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777bb4.svg)](https://www.php.net/)
[![License: GPL v2+](https://img.shields.io/badge/License-GPL%20v2%2B-blue.svg)](LICENSE.txt)

**datamints_analytics** counts frontend page views **on the server, without cookies**, without a
JavaScript tracker and without third parties. Raw hits are condensed into daily statistics once
a day and shown right in the TYPO3 backend: in the **Content > Analytics** module, as a compact
KPI header in the page module and as dashboard widgets. No consent banner is needed for the
tracking, and all data stays in your own TYPO3 database.

> **Most of the tracking works without any JavaScript.** Page views, visitors, bounces,
> referrers, devices and all reports come from the server and need neither a script nor
> consent. A small cookieless script is available as an **optional add-on** for active time,
> scroll depth and custom events. It is off by default and only measures after consent.

| | Server-side (default, no JavaScript, no consent) | Optional engagement script (after consent) |
|---|---|---|
| Page views, unique visitors | ✓ | – |
| Bounce rate, entry and next pages | ✓ | adds "read" bounces (≥ 30 s active or ≥ 75 % scrolled) |
| Referrers (incl. AI assistants), devices, browsers, languages, bots | ✓ | – |
| Export API for daily figures (JSON, token, off by default) | ✓ | – |
| New vs. returning visitors | ✓ | – |
| Record titles for detail pages (news, products …) | ✓ | – |
| Google Search Console data | ✓ (import) | – |
| Active time on page (median, share of "read" views) | – | ✓ |
| Scroll depth (25 / 50 / 75 / 100 %) | – | ✓ |
| Custom events with categories (buttons, downloads …) | – | ✓ |
| Coverage | every request that reaches TYPO3 | only visitors who gave consent |

![Analytics module with KPIs, trend and page views chart](Documentation/Images/module-overview.png)

## Features

- **Server-side tracking** via a PSR-15 middleware: no cookies, no client script. Editors who are
  logged in to the backend are not counted. This part works on its own; the engagement script
  below is a separate, optional layer on top.
- **Privacy by design**: visitors are recognised only through a hash of IP and user agent that is
  re-salted every day. IP addresses are never stored, raw data is deleted after a configurable
  period ([Privacy](Documentation/Privacy.md)).
- **Meaningful reports**: page views, unique visitors, bounce rate, new vs. returning visitors,
  referrers, next pages, low-traffic pages, outlier days, a yearly report and the trend compared
  with the previous period.
- **Detail pages with titles**: records shown through RouteEnhancers (news, products, events …)
  are listed with their record title, not just the page ID – and you can
  [plug in your own resolvers](Documentation/Extending.md).
- **Breakdowns** by device, browser (including the in-app browsers of Instagram, Facebook,
  TikTok and Snapchat), language and referrer type. Bots are detected and reported separately.
- **Google Search Console (optional)**: clicks, impressions, CTR, position and search queries per
  page, imported daily through a service account – no extra library required
  ([Search Console](Documentation/SearchConsole.md)).
- **Engagement and events (optional, off by default)**: active time, scroll depth, "read"
  bounces and custom events from `data-analytics-event` attributes, measured only after consent
  with a small cookieless script ([Configuration](Documentation/Configuration.md#engagement-and-events),
  [Privacy](Documentation/Privacy.md#optional-engagement-and-event-tracking)).
- **Export API (optional, off by default)**: a token-protected JSON interface with the aggregated
  daily figures per site, enabled and revoked by administrators in the backend or on the command
  line ([Export API](Documentation/ExportApi.md)).
- **AI assistants as a referrer type**: visits from ChatGPT, Perplexity, Claude, Gemini and
  similar assistants are reported as "AI assistant" instead of "external"
  ([Export API](Documentation/ExportApi.md#referrer-type-ai-assistant)).
- **Fits into the backend**: a KPI header above the page module (page views, visitors, bounce
  rate and active time for 7 or 30 days, with trends and markers for the days the page was
  changed), dashboard widgets and full dark mode support.
- **Multi-site ready**: tracking, engagement and Search Console are configured per site. Editors
  only see the sites in their web mounts, and lists that combine several sites (yearly report,
  dashboard) show which site a page belongs to.
- **Built for large sites**: measured with one year of data for 2,000 pages, every backend view
  loads in under a second. The daily aggregation only processes the last one or two days
  instead of the whole retention period ([Aggregation](Documentation/DataModel.md#aggregation)).

## Screenshots

All screenshots show generated test data.

**Visitors** – devices, browsers, referrers, languages, new vs. returning visitors and bots of a
page.

![Devices, browsers, referrers, languages, new vs. returning, bots](Documentation/Images/module-visitors.png)

**Google Search Console** – clicks, impressions, CTR, position and the top search queries of a
page (optional import).

![Search Console clicks, impressions, CTR and top queries](Documentation/Images/module-search-console.png)

**Page module** – KPIs with trends, page views and visitors per day and markers for the days
the page was changed, for the last 7 or 30 days, right above the content of every page.

![Analytics header in the page module with KPIs, trends and change markers](Documentation/Images/page-module-header.png)

**Dashboard widgets** – page views, visitors, top pages, organic landing pages and devices on
the TYPO3 dashboard.

![Dashboard with analytics widgets](Documentation/Images/dashboard-widgets.png)

**Yearly report** – visitor trend, top pages, "winners" (strongest growth within the year)
and special peaks of a calendar year.

![Yearly report with top pages, winners and peaks](Documentation/Images/module-yearly-report.png)

**Engagement (optional script)** – active time, median, measured bounce rate, share of "read"
views, scroll depth and the custom events of a page. Only shown when the engagement script is
enabled.

![Active time, median, measured bounce rate, scroll depth and events per page](Documentation/Images/module-engagement.png)

**Events (optional script)** – all custom events of a site: events per day by category, and the
categories with their events and trend. Only shown when the engagement script is enabled.

![Custom events per day by category, categories and events with trend](Documentation/Images/module-events.png)

## Quick start

```bash
composer require datamints/analytics
vendor/bin/typo3 extension:setup
```

Enable tracking per site in `config/sites/<site>/config.yaml` (it is **off by default**):

```yaml
analytics:
  enabled: true
```

Finally create the scheduler task **"Analytics: Aggregation"** (e.g. daily at night). The module
and the widgets only read aggregated data, so they stay empty until the task has run.

That is all you need for the server-side statistics. **Optionally**, switch on the engagement
script per site in `config/sites/<site>/settings.yaml` and pick how your consent tool blocks it
(Cookiebot, Usercentrics, custom attributes or a manual JavaScript call):

```yaml
analytics:
  engagement:
    enabled: true
    consentMode: cookiebot
```

See [Installation, step 6](Documentation/Installation.md#6-optional-enable-engagement-and-events)
for adding the site set and the consent modes.

Details, including the installation from the TER: [Installation](Documentation/Installation.md).

## Documentation

| Topic | Contents |
|---|---|
| [Installation](Documentation/Installation.md) | Requirements, Composer and TER installation, scheduler tasks |
| [Configuration](Documentation/Configuration.md) | Site configuration, extension configuration, excluded pages, engagement and consent modes |
| [Backend](Documentation/Backend.md) | Analytics module incl. engagement section and events view, yearly report, page module, dashboard widgets |
| [Export API](Documentation/ExportApi.md) | Optional token-protected JSON interface (off by default): enabling, token, calls, response format, security, AI assistant referrer type, upgrade wizards |
| [Google Search Console](Documentation/SearchConsole.md) | Step-by-step connection via service account, backfill, troubleshooting |
| [Privacy](Documentation/Privacy.md) | What is stored and what is not, visitor hashes, engagement tracking and consent, export API, data deletion |
| [Aggregation & data model](Documentation/DataModel.md) | How raw hits become statistics (incremental, per site), database tables |
| [Extending](Documentation/Extending.md) | Own record titles for RouteEnhancer detail pages, events and own modules for the engagement script |
| [Development](Documentation/Development.md) | Test data, running the tests (PHP and JavaScript), notes on the TYPO3 14 migration |

## Requirements

| | |
|---|---|
| TYPO3 | 14.1 or later, with the system extensions `backend`, `dashboard` and `scheduler` |
| PHP | 8.2 or later (`ext-openssl` for the Search Console import) |
| Extension key | `datamints_analytics` |
| Composer name | `datamints/analytics` |

Version 1.x for TYPO3 11.5 is maintained on the [`1.x` branch](https://github.com/datamintsGmbH/datamints_analytics/tree/1.x).

The backend module and the widgets are currently available in **German** only.

## Known limitations

- Time on page and scroll depth need the optional engagement script and are only available for
  visitors who gave consent; without it the extension stays purely server-side.
- Engagement figures (active time, scroll depth, "read" bounces, event shares) therefore refer
  only to the **measured** visitors, not to all page views. Server-side figures such as page
  views and visitors are not affected.
- Pages delivered entirely from a cache in front of TYPO3 (static file cache, CDN) never reach
  the middleware and are not counted.
- Identical IP and user agent (e.g. identical devices behind one NAT) count as one visitor.
- The referrer classification of `t.co` / `x.com` now uses exact host matching (no substring
  match), so social / external trends can show a step from the update date on.

## License

GPL-2.0-or-later, see [`LICENSE.txt`](LICENSE.txt).

The bot pattern list `Resources/Private/Data/crawler-user-agents.json` is taken from
[monperrus/crawler-user-agents](https://github.com/monperrus/crawler-user-agents) (MIT license,
see [`crawler-user-agents.LICENSE`](Resources/Private/Data/crawler-user-agents.LICENSE)).

## Author

Klaus-Peter Seher, [datamints GmbH](https://www.datamints.com/)
