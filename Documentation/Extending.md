# Extending: own titles for detail pages

[← Back to the README](../README.md)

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
