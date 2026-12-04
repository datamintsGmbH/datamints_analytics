# Extending

[← Back to the README](../README.md)

This page covers two extension points: [own titles for detail pages](#own-titles-for-detail-pages)
and [events and modules of the engagement script](#events-and-own-modules-engagement-script).

## Own titles for detail pages

For detail pages, the context (`content_namespace`, `content_identifier`) is read from the routing
arguments. The titles shown in the module come from resolvers implementing
`Datamints\Analytics\ContentContext\ContentContextResolverInterface`:

```php
interface ContentContextResolverInterface
{
    public function supports(string $pluginNamespace): bool;
    public function resolveLabel(string $pluginNamespace, string $identifier): ?string;
}
```

Shipped resolvers:

- `NewsContentContextResolver` (priority `10`) for `tx_news_pi1`, with the prefix "News: ".
- `GenericTcaLabelContentContextResolver` (priority `-100`) as a fallback for **every**
  RouteEnhancer whose aspect has a `tableName`. It reads the site configuration, respects
  `_arguments` renamings and uses the column from `TCA[...]['ctrl']['label']`. If the table has
  no TCA, it falls back to an existing `title` column.

Register your own resolver in `Configuration/Services.yaml`:

```yaml
Vendor\MyExt\Analytics\MyResolver:
  tags:
    - name: datamints.analytics.content_context_resolver
      priority: 20   # higher = asked first
```

## Events and own modules (engagement script)

Needs the optional [engagement and event tracking](Configuration.md#engagement-and-events) with the
module `events` enabled. Events are only recorded after consent.

### Events from markup

```html
<a href="/downloads/brochure.pdf"
   data-analytics-event="projektbroschuere-pdf"
   data-analytics-category="download">Brochure</a>
```

A click on the element (or a child of it) records the event. Without `data-analytics-category` the
category is `default`. Category and event name must match `[a-z0-9-]{1,40}`, otherwise the event is
ignored.

### JavaScript API

Commands go through the global queue `window.dmAnalytics`, which also works before the script has
loaded:

```js
window.dmAnalytics = window.dmAnalytics || [];
window.dmAnalytics.push(['track', 'kontakt', 'form-submit']);  // category, name
window.dmAnalytics.push(['consent', true]);                    // manual mode only
window.dmAnalytics.push(['use', function (core) { /* module */ }]);
```

At most 20 events are sent per page view. Events tracked before consent are dropped.

### Own module

`['use', fn]` registers a module. It runs once consent is given (immediately if it already is).
`fn` receives the core object:

| Member | Meaning |
|---|---|
| `core.track(category, name)` | Records an event. |
| `core.onFlush(fn)` | `fn()` is called before every beacon; the returned object is merged into the payload. The server ignores unknown keys (they are not stored), but they count toward the body limit of 4 KB and the JSON nesting depth of 4 – a beacon above either limit is dropped completely. |
| `core.onStop(fn)` | `fn()` is called when consent is withdrawn: remove listeners and observers here. |
| `core.config` | `endpoint`, `pageId`, `languageId`, `modules`, `manual`. |

```js
window.dmAnalytics.push(['use', function (core) {
    function onPlay() { core.track('video', 'play'); }
    document.addEventListener('play', onPlay, true);
    core.onStop(function () { document.removeEventListener('play', onPlay, true); });
}]);
```

Errors in a module are caught and never affect the other modules or the page. Because there is only
one script tag, blocking it for consent also blocks all own modules.
