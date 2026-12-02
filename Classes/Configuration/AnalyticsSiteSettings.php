<?php

declare(strict_types=1);

namespace Datamints\Analytics\Configuration;

final class AnalyticsSiteSettings
{
    /** @var int[] */
    public array $excludeDoktypes;

    /** @var int[] */
    public array $excludePageIds;

    public bool $enabled;

    public ?string $searchConsoleProperty;

    private function __construct()
    {
    }

    public static function fromSiteConfiguration(array $siteConfiguration): self
    {
        $analytics = $siteConfiguration['analytics'] ?? [];

        $settings = new self();
        $settings->enabled = (bool)($analytics['enabled'] ?? false);
        // 254 = Folder, 199 = Spacer, 4 = Shortcut, 7 = Mount Point.
        // Shortcuts/mount points never render their own content - visiting one
        // either redirects to (Shortcut) or transparently displays (Mount
        // Point) a different page, which gets its own, separate tracking
        // event. Counting the shortcut/mount point itself as a "page" too
        // would double-count that single visit and clutter rankings with
        // link-only nodes that have no real title/slug of their own.
        $settings->excludeDoktypes = array_map('intval', $analytics['excludeDoktypes'] ?? [254, 199, 4, 7]);
        $settings->excludePageIds = array_map('intval', $analytics['excludePageIds'] ?? []);
        $settings->searchConsoleProperty = $analytics['searchConsole']['property'] ?? null;

        return $settings;
    }
}
