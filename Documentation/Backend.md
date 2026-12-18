# Backend

[← Back to the README](../README.md)

The extension adds the module **Content > Analytics**, a compact analytics header in the page
module and a group of dashboard widgets. Non-admin users only see sites whose root page is inside their web mounts.
Page lists that combine several sites (yearly report, dashboard widgets, pages with little traffic) show the site's
website title next to each page, so that e.g. two "Kontakt" pages can be told apart. The
backend views are currently available in German only and support TYPO3's light and dark color
schemes.

## Analytics module

### Without a selected page: low-traffic pages

Without a page selected in the page tree, the module lists the pages with the least traffic of
all sites accessible to the user in the last 30 days – candidates for SEO work or for clean-up.

![List of pages with little traffic](Images/module-low-traffic.png)

### With a selected page: overview

Select a page to see its statistics for 7, 30, 90 or 365 days:

- **KPIs** – page views, unique visitors, sessions started on this page and bounce rate, each with
  the trend compared with the previous period
- **Page views chart** – outlier days are highlighted
- **Visitors** – devices, browsers, referrer types, languages, new vs. returning visitors, bots
  vs. humans
- **Content** – views of RouteEnhancer detail pages with the record title (e.g. "News: …")
- **Engagement** – shown if [engagement tracking](Configuration.md#engagement-and-events) is
  enabled for the page's site or engagement data exist for the period: average and median active time, bounce rate of the measured visits, how many bounces were
  nevertheless "read", scroll depth (25/50/75/100 %) and the events on this page. Values refer to
  the measured visits only.
- **Top referrer domains** and **next pages** (where visitors go from this page, aggregated and
  anonymous)
- **Sub pages** – ranking of the direct sub pages, including pages without any view
- **Google Search Console** – clicks, impressions, CTR, position and top queries, if
  [configured](SearchConsole.md)

![Analytics module overview of a page](Images/module-overview.png)

![Visitor breakdowns](Images/module-visitors.png)

![Engagement section of a page (optional script)](Images/module-engagement.png)

Pages whose type is listed in `excludeDoktypes` (default: folder, spacer, shortcut, mount point)
do not appear in the rankings and in the low-traffic list, because they are never counted.

### Events

The view **Events** lists the custom events of **one site at a time** (site selector at the top)
for 7, 30, 90 or 365 days: total events, share of visitors with an event, a stacked chart per
category and a list of categories that expands to the individual events. A click on an event shows
the pages on which it occurred (the 50 pages with the most events). The view only appears in the menu if engagement tracking is enabled
for at least one of your sites or custom events have already been collected.

![Events view with categories and daily chart](Images/module-events.png)

### Yearly report

Switch the view from *Übersicht* to *Jahresbericht* to get the development of a calendar year:
visitor trend, top pages, "winners" (strongest growth from the first to the second half of the
year) and special peaks.

![Yearly report](Images/module-yearly-report.png)

### Export API

Administrators additionally get the view **Export API**. For each site it shows whether the
[export API](ExportApi.md) is active, the endpoint URL, who enabled it and the last access, and
offers **Aktivieren**, **Neues Token erzeugen**, **Deaktivieren** and a field for allowed IPs /
CIDR ranges. The token is shown only once, right after enabling or renewing it. Other users do
not see this view.

### Dark mode

All views and charts follow the color scheme chosen in the backend user settings and switch live.

![Analytics module in dark mode](Images/module-dark-mode.png)

## Page module

Above the content columns of every page, the page module shows a compact analytics header. It
answers "how is this page doing, and did my last change make a difference?" without leaving the
page module.

- **Period (7 T / 30 T):** switches between the last 7 and the last 30 days without reloading the
  page. The KPIs cover the complete days up to yesterday; today is still incomplete and is only
  shown as the last point of the chart.
- **KPI row:** page views, visitors and bounce rate of the page, plus the median active time
  (if the engagement script is enabled) and Google clicks with the average position (if Search
  Console is connected). KPIs without data are left out. Each value shows its trend against the
  same number of days directly before; without data in that previous period there is no trend.
- **Google clicks:** Google's data arrives with a delay of 2–3 days, so the clicks cover the same
  number of days up to the latest day with data, and the note names that day (e.g. "bis 06.12.").
  The previous period is shifted accordingly.
- **Chart:** page views and visitors per day. A dashed vertical line marks every day on which the
  page, one of its translations or one of its content elements (including deleted ones) was
  changed, based on the record history; the tooltip shows the number of changes. Changes made in
  a workspace count on the day they are published. The chart is also shown for pages that were
  changed but not viewed in the period.
- **Details:** opens the page in the Analytics module with the selected period. The module's
  period additionally includes today, so its numbers can be slightly higher.

![Analytics header in the page module](Images/page-module-header.png)

## Dashboard widgets

All widgets are in the widget group **Analytics** and summarise the sites accessible to the user.

| Widget | Period |
|---|---|
| Page views today | today |
| Unique visitors | 7 days |
| Page views (bar chart) | 30 days |
| Top pages | 7 days |
| Top organic landing pages (referrer type `search`) | 30 days |
| Device breakdown | 30 days |
| Browser breakdown | 30 days |
| GSC: clicks & impressions | 28 days |
| GSC: top search queries | 28 days |
| GSC: opportunities (≥ 100 impressions, CTR < 2 %, position 5–15) | 28 days |

![Dashboard with analytics widgets](Images/dashboard-widgets.png)
