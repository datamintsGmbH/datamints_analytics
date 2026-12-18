<?php

declare(strict_types=1);

namespace Datamints\Analytics\ExportApi;

use Datamints\Analytics\ContentContext\ContentContextResolverRegistry;
use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\Service\AggregationState;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Builds the JSON structure of the export API from the daily summary tables.
 * Days are UTC day starts, exactly as written by the aggregation.
 */
class ExportDataBuilder
{
    private const CHANNELS = ['direct', 'search', 'social', 'external', 'ai'];

    /** @var array<string, ?string> */
    private array $routerUrls = [];

    /** @var array<string, ?string> */
    private array $labels = [];

    private string $origin = '';

    /** @var array<int, array{title: ?string, deleted: bool}> */
    private array $pageRecords = [];

    /** @var array<string, ?string> */
    private array $pageTitles = [];

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly SummaryRepository $summaryRepository,
        private readonly AggregationState $aggregationState,
        private readonly ContentContextResolverRegistry $contentContextResolverRegistry,
    ) {}

    /**
     * @param ?string $requestOrigin scheme://host[:port] of the current request, used when the site base has no host
     */
    public function build(Site $site, \DateTimeImmutable $from, \DateTimeImmutable $to, ?string $requestOrigin = null): array
    {
        $this->routerUrls = [];
        $this->pageRecords = [];
        $this->pageTitles = [];
        $this->labels = [];
        $this->origin = $this->siteOrigin($site) ?: rtrim((string)$requestOrigin, '/');
        $identifier = $site->getIdentifier();
        $dataSince = $this->summaryRepository->getEarliestAggregatedDay([$identifier]);
        $lastDay = $this->aggregationState->lastCompleteDay($identifier);
        $base = $this->origin . rtrim($site->getBase()->getPath(), '/') . '/';

        $result = [
            'api_version' => 1,
            'site' => $identifier,
            'base' => $base,
            'data_since' => $dataSince !== null ? gmdate('Y-m-d', $dataSince) : null,
            'aggregated_until' => $lastDay !== null ? gmdate('Y-m-d', $lastDay) : null,
            'retention_days' => (int)($GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['datamints_analytics']['retentionDays'] ?? 30),
            'days' => [],
        ];
        if ($dataSince === null || $lastDay === null) {
            return $result;
        }

        $fromDay = max($this->dayStart($from), $dataSince);
        $toDay = min($this->dayStart($to), $lastDay);
        if ($fromDay > $toDay) {
            return $result;
        }

        $siteRows = $this->groupByDay($this->fetch('tx_analytics_summary_site', $identifier, $fromDay, $toDay));
        $pageRows = $this->groupByDay($this->fetch('tx_analytics_summary_page', $identifier, $fromDay, $toDay));
        $bounceRows = $this->groupByDay($this->fetch('tx_analytics_summary_bounce', $identifier, $fromDay, $toDay));
        $referrerRows = $this->groupByDay($this->fetch('tx_analytics_summary_referrer', $identifier, $fromDay, $toDay));

        for ($day = $fromDay; $day <= $toDay; $day += 86400) {
            $entryPages = $this->entryPages($site, $bounceRows[$day] ?? []);
            $siteRow = ($siteRows[$day] ?? [])[0] ?? [];
            $channels = array_fill_keys(self::CHANNELS, 0);
            foreach ($referrerRows[$day] ?? [] as $row) {
                if (isset($channels[$row['referrer_type']])) {
                    $channels[$row['referrer_type']] += (int)$row['hits'];
                }
            }

            $result['days'][] = [
                'day' => gmdate('Y-m-d', $day),
                'site' => [
                    'pageviews' => (int)($siteRow['pageviews'] ?? 0),
                    'unique_visitors' => (int)($siteRow['unique_visitors'] ?? 0),
                    'entries' => array_sum(array_column($entryPages, 'entries')),
                    'bounces' => array_sum(array_column($entryPages, 'bounces')),
                ],
                'pages' => $this->pages($site, $pageRows[$day] ?? []),
                'entry_pages' => $entryPages,
                'channels' => $channels,
            ];
        }

        return $result;
    }

    private function dayStart(\DateTimeImmutable $date): int
    {
        return (int)(new \DateTimeImmutable($date->format('Y-m-d') . ' 00:00:00', new \DateTimeZone('UTC')))->getTimestamp();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetch(string $table, string $site, int $fromDay, int $toDay): array
    {
        $queryBuilder = $this->connectionPool->getConnectionForTable($table)->createQueryBuilder();

        return $queryBuilder
            ->select('*')
            ->from($table)
            ->where(
                $queryBuilder->expr()->eq('site_identifier', $queryBuilder->createNamedParameter($site)),
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($fromDay, Connection::PARAM_INT)),
                $queryBuilder->expr()->lte('day', $queryBuilder->createNamedParameter($toDay, Connection::PARAM_INT)),
            )
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<int, list<array<string, mixed>>>
     */
    private function groupByDay(array $rows): array
    {
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int)$row['day']][] = $row;
        }

        return $grouped;
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function pages(Site $site, array $rows): array
    {
        $pages = [];
        foreach ($rows as $row) {
            $pageId = (int)$row['page_id'];
            $language = (int)$row['language_uid'];
            $hasContent = ($row['content_namespace'] ?? '') !== '' && ($row['content_identifier'] ?? '') !== '';
            $path = (string)($row['url_path'] ?? '');

            if ($path !== '') {
                $url = $this->origin . $path;
            } elseif (!$hasContent) {
                $url = $this->routerUrl($site, $pageId, $language);
            } else {
                $url = null;
            }

            $title = $hasContent
                ? $this->label((string)$row['content_namespace'], (string)$row['content_identifier'])
                : $this->pageTitle($pageId, $language);

            $pages[] = [
                'url' => $url,
                'page_id' => $pageId,
                'language' => $language,
                'content' => $hasContent
                    ? ['namespace' => (string)$row['content_namespace'], 'identifier' => (string)$row['content_identifier']]
                    : null,
                'title' => $title,
                'pageviews' => (int)$row['pageviews'],
                'unique_visitors' => (int)$row['unique_visitors'],
            ];
        }

        usort($pages, static fn(array $a, array $b): int => [$b['pageviews'], (string)$a['url']] <=> [$a['pageviews'], (string)$b['url']]);

        return $pages;
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function entryPages(Site $site, array $rows): array
    {
        $entries = [];
        foreach ($rows as $row) {
            $pageId = (int)$row['page_id'];
            $entries[] = [
                'page_id' => $pageId,
                'url' => $this->routerUrl($site, $pageId, 0),
                'entries' => (int)$row['sessions'],
                'bounces' => (int)$row['bounces'],
            ];
        }
        usort($entries, static fn(array $a, array $b): int => $b['entries'] <=> $a['entries']);

        return $entries;
    }

    private function label(string $namespace, string $identifier): ?string
    {
        $key = $namespace . "\0" . $identifier;
        if (!array_key_exists($key, $this->labels)) {
            $this->labels[$key] = $this->contentContextResolverRegistry->resolveLabel($namespace, $identifier);
        }

        return $this->labels[$key];
    }

    private function siteOrigin(Site $site): string
    {
        $base = $site->getBase();
        if ($base->getHost() === '') {
            return '';
        }

        return $base->getScheme() . '://' . $base->getHost() . ($base->getPort() !== null ? ':' . $base->getPort() : '');
    }

    private function routerUrl(Site $site, int $pageId, int $language): ?string
    {
        $key = $pageId . '/' . $language;
        if (array_key_exists($key, $this->routerUrls)) {
            return $this->routerUrls[$key];
        }
        $url = null;
        if ($this->pageRecord($pageId)['deleted'] === false) {
            try {
                $url = (string)$site->getRouter()->generateUri($pageId, ['_language' => $language]);
                if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
                    $url = $this->origin . $url;
                }
            } catch (\Throwable) {
                $url = null;
            }
        }

        return $this->routerUrls[$key] = $url;
    }

    /**
     * Title of the translated page record, falling back to the default language title.
     */
    private function pageTitle(int $pageId, int $language): ?string
    {
        $default = $this->pageRecord($pageId)['title'];
        if ($language <= 0 || $default === null) {
            return $default;
        }
        $key = $pageId . '/' . $language;
        if (array_key_exists($key, $this->pageTitles)) {
            return $this->pageTitles[$key];
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll();
        $title = $queryBuilder
            ->select('title')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('l10n_parent', $queryBuilder->createNamedParameter($pageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($language, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('deleted', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();

        return $this->pageTitles[$key] = is_string($title) && $title !== '' ? $title : $default;
    }

    /**
     * @return array{title: ?string, deleted: bool}
     */
    private function pageRecord(int $pageId): array
    {
        if (isset($this->pageRecords[$pageId])) {
            return $this->pageRecords[$pageId];
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll();
        $row = $queryBuilder
            ->select('title', 'deleted')
            ->from('pages')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($pageId, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();

        if ($row === false || (int)$row['deleted'] === 1) {
            return $this->pageRecords[$pageId] = ['title' => null, 'deleted' => true];
        }

        return $this->pageRecords[$pageId] = ['title' => (string)$row['title'], 'deleted' => false];
    }
}
