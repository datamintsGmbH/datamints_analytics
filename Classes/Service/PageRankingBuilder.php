<?php

declare(strict_types=1);

namespace Datamints\Analytics\Service;

use Datamints\Analytics\Domain\Repository\PageRepository;

/**
 * Turns a plain "page_id => pageviews" map into the enriched, ranked shape
 * shared by the Dashboard's "Top-Seiten" widget and the Analytics backend
 * module's "Unterseiten" section: sorted descending, with title/slug resolved
 * and a sharePercent relative to the highest value in the set.
 */
class PageRankingBuilder
{
    private const MIN_PAGEVIEWS_FOR_GROWTH_RANKING = 10;

    /**
     * @var PageRepository
     */
    private $pageRepository;

    public function __construct(PageRepository $pageRepository, private readonly ?SiteLabelResolver $siteLabelResolver = null)
    {
        $this->pageRepository = $pageRepository;
    }

    /**
     * With a SiteLabelResolver (always in the DI container) every row gets a "site"
     * label, non-empty only if the list spans several sites.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function labelSites(array $rows): array
    {
        return $this->siteLabelResolver?->labelPagesIfMixed($rows) ?? $rows;
    }

    /**
     * @param array<int,int> $pageviewsByPageId
     * @param bool $labelSites false for lists that cannot span sites
     * @return array<int, array{page_id: int, title: string, slug: string, pageviews: int, sharePercent: int}>
     */
    public function build(array $pageviewsByPageId, bool $ascending = false, ?int $limit = null, bool $labelSites = true): array
    {
        if ($pageviewsByPageId === []) {
            return [];
        }

        if ($ascending) {
            asort($pageviewsByPageId);
        } else {
            arsort($pageviewsByPageId);
        }

        if ($limit !== null) {
            $pageviewsByPageId = array_slice($pageviewsByPageId, 0, $limit, true);
        }

        if ($pageviewsByPageId === []) {
            return [];
        }

        $maxPageviews = max($pageviewsByPageId);

        $rows = [];
        foreach ($pageviewsByPageId as $pageId => $pageviews) {
            $titleAndSlug = $this->pageRepository->getTitleAndSlug($pageId);

            $rows[] = [
                'page_id' => $pageId,
                'title' => $titleAndSlug['title'],
                'slug' => $titleAndSlug['slug'],
                'pageviews' => $pageviews,
                'sharePercent' => $maxPageviews > 0 ? (int)round($pageviews / $maxPageviews * 100) : 0,
            ];
        }

        // Lists within one page's tree (subpages, next pages) never span sites: skip the per-row site lookup.
        return $labelSites ? $this->labelSites($rows) : $rows;
    }

    /**
     * @param array<int,int> $firstHalf page_id => pageviews
     * @param array<int,int> $secondHalf page_id => pageviews
     * @return array<int, array{page_id: int, title: string, slug: string, pageviews: int, growthPercent: ?int, growthLabel: string}>
     */
    public function buildGrowthRanking(array $firstHalf, array $secondHalf, int $limit): array
    {
        $withPercent = [];
        $neu = [];

        foreach ($secondHalf as $pageId => $pageviews) {
            if ($pageviews < self::MIN_PAGEVIEWS_FOR_GROWTH_RANKING) {
                continue;
            }

            $first = $firstHalf[$pageId] ?? 0;

            // A first-half count below the same floor makes the percentage itself
            // noise (e.g. 1 -> 11 reads as "+1000%" despite being a smaller absolute
            // gain than 200 -> 280's +40%) - treat it like a brand-new page instead.
            if ($first >= self::MIN_PAGEVIEWS_FOR_GROWTH_RANKING) {
                $growthPercent = (int)round(($pageviews - $first) / $first * 100);

                // A "Gewinner" list showing a page that lost traffic would mislead
                // whoever presents it; declines are not winners, drop them entirely.
                if ($growthPercent < 0) {
                    continue;
                }

                $withPercent[] = [
                    'page_id' => $pageId,
                    'pageviews' => $pageviews,
                    'growthPercent' => $growthPercent,
                    'growthLabel' => sprintf('%+d%%', $growthPercent),
                ];
            } else {
                $neu[] = [
                    'page_id' => $pageId,
                    'pageviews' => $pageviews,
                    'growthPercent' => null,
                    'growthLabel' => 'neu',
                ];
            }
        }

        usort($withPercent, static fn (array $a, array $b): int => $b['growthPercent'] <=> $a['growthPercent']);
        usort($neu, static fn (array $a, array $b): int => $b['pageviews'] <=> $a['pageviews']);

        $combined = array_slice(array_merge($withPercent, $neu), 0, $limit);

        return $this->labelSites(array_map(
            function (array $row): array {
                $titleAndSlug = $this->pageRepository->getTitleAndSlug($row['page_id']);

                return [
                    'page_id' => $row['page_id'],
                    'title' => $titleAndSlug['title'],
                    'slug' => $titleAndSlug['slug'],
                    'pageviews' => $row['pageviews'],
                    'growthPercent' => $row['growthPercent'],
                    'growthLabel' => $row['growthLabel'],
                ];
            },
            $combined
        ));
    }
}
