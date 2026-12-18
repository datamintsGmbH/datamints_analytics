# Configuration

[← Back to the README](../README.md)

## Site configuration

Tracking is configured per site in `config/sites/<site>/config.yaml` and is **off by default**:

```yaml
analytics:
  enabled: true
  # optional – default: [254, 199, 4, 7] (folder, spacer, shortcut, mount point)
  excludeDoktypes: [254, 199, 4, 7]
  # optional – exclude single pages from tracking
  excludePageIds: [123, 456]
  # optional – Google Search Console property of this site
  searchConsole:
    property: 'sc-domain:example.com'
```

| Option | Default | Meaning |
|---|---|---|
| `enabled` | `false` | Switches tracking on for this site. |
| `excludeDoktypes` | `[254, 199, 4, 7]` | Page types that are never counted. Shortcuts and mount points are excluded by default because they have no content of their own – the target page is counted anyway, otherwise a visit would be counted twice. Pages with these types are also hidden from the rankings in the module. |
| `excludePageIds` | `[]` | Single pages that are never counted. |
| `searchConsole.property` | – | Property identifier for the [Google Search Console](SearchConsole.md) import. Sites without a property are skipped by the import. |

## Engagement and events

Time on page, scroll depth and custom events are optional and configured through a **site set**
with site settings. See [Installation](Installation.md#6-optional-enable-engagement-and-events)
for how to add the set; the privacy side is covered in [Privacy](Privacy.md#optional-engagement-and-event-tracking).
Settings live in `config/sites/<site>/settings.yaml` (or in the *Sites > Settings* backend module):

```yaml
analytics:
  engagement:
    enabled: true
    modules: [engagement, events]
    consentMode: cookiebot
```

| Setting | Default | Meaning |
|---|---|---|
| `analytics.engagement.enabled` | `false` | Switches the feature on. Only effective if `analytics.enabled` is `true` in the site configuration. |
| `analytics.engagement.modules` | `[engagement, events]` | Active modules: `engagement` (active time, scroll depth) and `events` (custom events). The server enforces this as well: without `engagement` no time or scroll depth is stored, without `events` no custom events. |
| `analytics.engagement.consentMode` | `manual` | How the script is held back until consent, see below. |
| `analytics.engagement.consentService` | empty | Only used in mode `usercentrics`: the name or ID of the service in Usercentrics. Ignored in all other modes. |
| `analytics.engagement.consentAttributes` | empty | Only for mode `custom`: attributes for the script tag, format `attr="value" attr2="value"`. |
| `analytics.engagement.maxEventTypesPerDay` | `50` | Maximum number of different (category, name) events per site and day. New combinations above the limit are dropped, known ones keep counting. |

### Consent modes

The script is one file (`engagement.js`) in one `<script>` tag with `id="dm-analytics"`. The mode
decides how this tag is blocked until the visitor agrees. In every mode except `none` the script
itself also measures nothing before consent (in mode `none` it starts measuring right away).

| Mode | Script tag | Example |
|---|---|---|
| `none` | plain `<script defer src=…>` | No consent tool; only if you have concluded that none is needed. |
| `cookiebot` | `type="text/plain" data-cookieconsent="statistics"` | Cookiebot activates the tag when "statistics" is accepted. |
| `usercentrics` | `type="text/plain" data-usercentrics="<consentService>"` | `consentService: '<service name>'` (the name or ID of the service as configured in Usercentrics). With an empty `consentService` the script stays blocked. |
| `custom` | `type="text/plain"` plus your own attributes | `consentAttributes: 'data-consent-category="statistics"'` |
| `manual` (default) | `data-consent="manual"`, nothing is measured | You grant consent yourself from JavaScript, see below. |

Own attributes in mode `custom` must be lowercase and are filtered: `src`, `type`, event handler
attributes (`on…`) and the attributes set by the extension cannot be overridden.

**CCM19 and other tools:** use mode `custom` with the attributes your consent tool requires for
blocking a script (see the documentation of the tool). The extension does not ship a preset for
them.

**Manual mode** keeps the script loaded but inactive until you call it, for example from your own
consent callback:

```js
window.dmAnalytics = window.dmAnalytics || [];
window.dmAnalytics.push(['consent', true]);   // start measuring
window.dmAnalytics.push(['consent', false]);  // stop, discard collected values
```

### Operating notes

- **Flush the page cache** after enabling or disabling engagement tracking or changing its
  settings: the script tag is part of the cached page HTML.
- **Pages excluded** via `excludePageIds` or `excludeDoktypes` get no script tag (they have no
  page view to enrich).
- **Scroll depth limitation:** the scroll depth is measured against the height of the document.
  Layouts in which only an inner element scrolls (the document itself does not) report 100 %.
- **Reverse proxy / TLS termination:** the endpoint only accepts beacons whose `Origin` (or
  `Referer`) matches the site base including scheme and port. Behind a proxy that terminates TLS,
  configure `$GLOBALS['TYPO3_CONF_VARS']['SYS']['reverseProxyIP']` and `reverseProxySSL`,
  otherwise TYPO3 sees `http` and all beacons are dropped.

- **Export API:** HTTPS detection, client IP, IP list and failed-attempt lock of the
  [export API](ExportApi.md#reverse-proxy-cdn-and-the-authorization-header) rely on the same
  `reverseProxyIP` / `reverseProxySSL` settings. Without them behind a proxy, every API call is
  answered with 403 or all callers share the proxy's IP.

## Extension configuration

*Admin Tools > Settings > Extension Configuration > datamints_analytics*, or in code via
`$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['datamints_analytics'][…]`:

| Option | Default | Meaning |
|---|---|---|
| `retentionDays` | `30` | Days after which raw hits (`tx_analytics_event`) and the visitor recognition table (`tx_analytics_visitor_seen`) are deleted. Aggregated statistics are kept. |
| `searchConsoleServiceAccountKeyFile` | empty | Absolute path to the JSON key file of the Google service account (outside the web root). Empty = Search Console import disabled. |

## Cache and scheduler

The beacon rate limiter keeps its counters in the cache `datamints_analytics_ratelimit` (file
backend, lifetime 120 seconds). Run the core scheduler task **"Caching framework garbage
collection"** regularly so expired cache files are removed.

## Encryption key

`$GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey']` must be set. The salt for the visitor hashes
is derived from it. If the key changes, all visitors count as "new" from then on.
