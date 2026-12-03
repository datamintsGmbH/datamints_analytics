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

## Extension configuration

*Admin Tools > Settings > Extension Configuration > datamints_analytics*, or in code via
`$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['datamints_analytics'][…]`:

| Option | Default | Meaning |
|---|---|---|
| `retentionDays` | `30` | Days after which raw hits (`tx_analytics_event`) and the visitor recognition table (`tx_analytics_visitor_seen`) are deleted. Aggregated statistics are kept. |
| `searchConsoleServiceAccountKeyFile` | empty | Absolute path to the JSON key file of the Google service account (outside the web root). Empty = Search Console import disabled. |

## Encryption key

`$GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey']` must be set. The salt for the visitor hashes
is derived from it. If the key changes, all visitors count as "new" from then on.
