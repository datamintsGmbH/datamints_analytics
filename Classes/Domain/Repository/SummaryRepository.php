<?php

declare(strict_types=1);

namespace Datamints\Analytics\Domain\Repository;

use Datamints\Analytics\Service\PageTransitionAggregator;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class SummaryRepository
{
    /**
     * @var PageTransitionAggregator
     */
    private $pageTransitionAggregator;

    public function __construct(?PageTransitionAggregator $pageTransitionAggregator = null)
    {
        $this->pageTransitionAggregator = $pageTransitionAggregator ?? new PageTransitionAggregator();
    }

    public function getPageSummary(int $pageId, int $days): array
    {
        $since = $this->daysAgoTimestamp($days);
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_page');
        $queryBuilder = $connection->createQueryBuilder();

        return $queryBuilder
            ->selectLiteral(
                'content_namespace',
                'content_identifier',
                'SUM(pageviews) AS pageviews',
                'SUM(unique_visitors) AS unique_visitors'
            )
            ->from('tx_analytics_summary_page')
            ->where(
                $queryBuilder->expr()->eq('page_id', $queryBuilder->createNamedParameter($pageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($since, Connection::PARAM_INT))
            )
            ->groupBy('content_namespace', 'content_identifier')
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * @param string[] $siteIdentifiers
     */
    public function getTotalPageviewsForSites(array $siteIdentifiers, int $sinceDaysAgo): int
    {
        return $this->sumSiteSummaryColumnForSites('pageviews', $siteIdentifiers, $sinceDaysAgo);
    }

    /**
     * @param string[] $siteIdentifiers
     */
    public function getTotalUniqueVisitorsForSites(array $siteIdentifiers, int $sinceDaysAgo): int
    {
        return $this->sumSiteSummaryColumnForSites('unique_visitors', $siteIdentifiers, $sinceDaysAgo);
    }

    /**
     * @param string[] $siteIdentifiers
     * @return array<string,int>
     */
    public function getDailyPageviewsSeriesForSites(array $siteIdentifiers, int $days): array
    {
        if ($siteIdentifiers === []) {
            return [];
        }

        $since = $this->daysAgoTimestamp($days);
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_site');
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->selectLiteral('day', 'SUM(pageviews) AS pageviews')
            ->from('tx_analytics_summary_site')
            ->where(
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($since, Connection::PARAM_INT)),
                $queryBuilder->expr()->in('site_identifier', $queryBuilder->createNamedParameter($siteIdentifiers, Connection::PARAM_STR_ARRAY))
            )
            ->groupBy('day')
            ->orderBy('day', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative();

        $series = [];
        foreach ($rows as $row) {
            $series[(new \DateTimeImmutable('@' . $row['day']))->format('Y-m-d')] = (int)$row['pageviews'];
        }

        return $series;
    }

    /**
     * @param string[] $siteIdentifiers
     * @return array<string,int>
     */
    public function getDeviceBreakdownForSites(array $siteIdentifiers, int $days): array
    {
        return $this->getDimensionBreakdownForSites('tx_analytics_summary_device', 'device_type', $siteIdentifiers, $days);
    }

    /**
     * @param string[] $siteIdentifiers
     * @return array<string,int>
     */
    public function getBrowserBreakdownForSites(array $siteIdentifiers, int $days): array
    {
        return $this->getDimensionBreakdownForSites('tx_analytics_summary_browser', 'browser', $siteIdentifiers, $days);
    }

    /**
     * @param string[] $siteIdentifiers
     * @return array<int, array{page_id: int, pageviews: int}>
     */
    public function getTopPagesForSites(array $siteIdentifiers, int $days, int $limit): array
    {
        if ($siteIdentifiers === []) {
            return [];
        }

        $since = $this->daysAgoTimestamp($days);
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_page');
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->selectLiteral('page_id', 'SUM(pageviews) AS pageviews')
            ->from('tx_analytics_summary_page')
            ->where(
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($since, Connection::PARAM_INT)),
                $queryBuilder->expr()->in('site_identifier', $queryBuilder->createNamedParameter($siteIdentifiers, Connection::PARAM_STR_ARRAY))
            )
            ->groupBy('page_id')
            ->orderBy('pageviews', 'DESC')
            ->setMaxResults($limit)
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(
            static function (array $row): array {
                return ['page_id' => (int)$row['page_id'], 'pageviews' => (int)$row['pageviews']];
            },
            $rows
        );
    }

    /**
     * Pageviews arrived at via a search-engine referrer (approximates
     * "organic landing pages" - without real sessions, every pageview with a
     * search referrer counts, not just the first one of a visit).
     *
     * @param string[] $siteIdentifiers
     * @return array<int,int> page_id => hits
     */
    public function getSearchLandingPageviewsForSites(array $siteIdentifiers, int $days): array
    {
        if ($siteIdentifiers === []) {
            return [];
        }

        $since = $this->daysAgoTimestamp($days);
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_referrer');
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->selectLiteral('page_id', 'SUM(hits) AS hits')
            ->from('tx_analytics_summary_referrer')
            ->where(
                $queryBuilder->expr()->eq('referrer_type', $queryBuilder->createNamedParameter('search')),
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($since, Connection::PARAM_INT)),
                $queryBuilder->expr()->in('site_identifier', $queryBuilder->createNamedParameter($siteIdentifiers, Connection::PARAM_STR_ARRAY))
            )
            ->groupBy('page_id')
            ->executeQuery()
            ->fetchAllAssociative();

        $map = [];
        foreach ($rows as $row) {
            $map[(int)$row['page_id']] = (int)$row['hits'];
        }

        return $map;
    }

    /**
     * @param string[] $siteIdentifiers
     * @return array{human: int, bot: int}
     */
    public function getTrafficTypeBreakdownForSites(array $siteIdentifiers, int $days): array
    {
        $breakdown = ['human' => 0, 'bot' => 0];
        if ($siteIdentifiers === []) {
            return [];
        }

        $since = $this->daysAgoTimestamp($days);
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_traffic');
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->selectLiteral('is_bot', 'SUM(hits) AS hits')
            ->from('tx_analytics_summary_traffic')
            ->where(
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($since, Connection::PARAM_INT)),
                $queryBuilder->expr()->in('site_identifier', $queryBuilder->createNamedParameter($siteIdentifiers, Connection::PARAM_STR_ARRAY))
            )
            ->groupBy('is_bot')
            ->executeQuery()
            ->fetchAllAssociative();

        foreach ($rows as $row) {
            $breakdown[(int)$row['is_bot'] === 1 ? 'bot' : 'human'] = (int)$row['hits'];
        }

        return $breakdown;
    }

    /**
     * @return array{human: int, bot: int}
     */
    public function getTrafficTypeBreakdownForPage(int $pageId, int $days): array
    {
        $breakdown = ['human' => 0, 'bot' => 0];

        $since = $this->daysAgoTimestamp($days);
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_traffic');
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->selectLiteral('is_bot', 'SUM(hits) AS hits')
            ->from('tx_analytics_summary_traffic')
            ->where(
                $queryBuilder->expr()->eq('page_id', $queryBuilder->createNamedParameter($pageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($since, Connection::PARAM_INT))
            )
            ->groupBy('is_bot')
            ->executeQuery()
            ->fetchAllAssociative();

        foreach ($rows as $row) {
            $breakdown[(int)$row['is_bot'] === 1 ? 'bot' : 'human'] = (int)$row['hits'];
        }

        return $breakdown;
    }

    /**
     * Engagement figures of one page (all languages and content groups summed).
     *
     * $offsetDays shifts the window of $days + 1 day buckets back in time; the previous
     * period for trends is $offsetDays = $days + 1.
     *
     * The median over several days is the mean of the daily medians weighted by
     * engaged_views - an approximation, a true median is not recoverable from aggregates.
     *
     * @return array{pageviews: int, engaged_views: int, engaged_ms_avg: ?int, engaged_ms_median: ?int, scroll: array{25: int, 50: int, 75: int, 100: int}, sessions_measured: int, bounces_measured: int, bounces_engaged: int}
     */
    public function getEngagementForPage(int $pageId, int $days, int $offsetDays = 0): array
    {
        [$from, $to] = $this->periodBounds($days, $offsetDays);
        $pool = GeneralUtility::makeInstance(ConnectionPool::class);

        $pageQuery = $pool->getConnectionForTable('tx_analytics_summary_page')->createQueryBuilder();
        $pageRow = $pageQuery
            ->selectLiteral(
                'SUM(pageviews) AS pageviews',
                'SUM(engaged_views) AS engaged_views',
                'SUM(engaged_ms_sum) AS engaged_ms_sum',
                'SUM(engaged_views * engaged_ms_median) AS median_weighted',
                'SUM(scroll_25) AS scroll_25',
                'SUM(scroll_50) AS scroll_50',
                'SUM(scroll_75) AS scroll_75',
                'SUM(scroll_100) AS scroll_100'
            )
            ->from('tx_analytics_summary_page')
            ->where(
                $pageQuery->expr()->eq('page_id', $pageQuery->createNamedParameter($pageId, Connection::PARAM_INT)),
                $pageQuery->expr()->gte('day', $pageQuery->createNamedParameter($from, Connection::PARAM_INT)),
                $pageQuery->expr()->lt('day', $pageQuery->createNamedParameter($to, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchAssociative() ?: [];

        $bounceQuery = $pool->getConnectionForTable('tx_analytics_summary_bounce')->createQueryBuilder();
        $bounceRow = $bounceQuery
            ->selectLiteral(
                'SUM(sessions_measured) AS sessions_measured',
                'SUM(bounces_measured) AS bounces_measured',
                'SUM(bounces_engaged) AS bounces_engaged'
            )
            ->from('tx_analytics_summary_bounce')
            ->where(
                $bounceQuery->expr()->eq('page_id', $bounceQuery->createNamedParameter($pageId, Connection::PARAM_INT)),
                $bounceQuery->expr()->gte('day', $bounceQuery->createNamedParameter($from, Connection::PARAM_INT)),
                $bounceQuery->expr()->lt('day', $bounceQuery->createNamedParameter($to, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchAssociative() ?: [];

        $engagedViews = (int)($pageRow['engaged_views'] ?? 0);

        return [
            'pageviews' => (int)($pageRow['pageviews'] ?? 0),
            'engaged_views' => $engagedViews,
            'engaged_ms_avg' => $engagedViews > 0 ? (int)round((int)$pageRow['engaged_ms_sum'] / $engagedViews) : null,
            'engaged_ms_median' => $engagedViews > 0 ? (int)round((float)$pageRow['median_weighted'] / $engagedViews) : null,
            'scroll' => [
                25 => (int)($pageRow['scroll_25'] ?? 0),
                50 => (int)($pageRow['scroll_50'] ?? 0),
                75 => (int)($pageRow['scroll_75'] ?? 0),
                100 => (int)($pageRow['scroll_100'] ?? 0),
            ],
            'sessions_measured' => (int)($bounceRow['sessions_measured'] ?? 0),
            'bounces_measured' => (int)($bounceRow['bounces_measured'] ?? 0),
            'bounces_engaged' => (int)($bounceRow['bounces_engaged'] ?? 0),
        ];
    }

    /**
     * Custom events on one page, most frequent first. share is the event's unique visitors
     * relative to the page's measured visitors (both summed over the period); null without
     * measured visitors.
     *
     * @return list<array{category: string, name: string, hits: int, unique_visitors: int, share: ?float}>
     */
    public function getCustomEventsForPage(int $pageId, int $days): array
    {
        $since = $this->daysAgoTimestamp($days);
        $pool = GeneralUtility::makeInstance(ConnectionPool::class);

        $visitorQuery = $pool->getConnectionForTable('tx_analytics_summary_page')->createQueryBuilder();
        $measuredVisitors = (int)($visitorQuery
            ->selectLiteral('SUM(measured_visitors)')
            ->from('tx_analytics_summary_page')
            ->where(
                $visitorQuery->expr()->eq('page_id', $visitorQuery->createNamedParameter($pageId, Connection::PARAM_INT)),
                $visitorQuery->expr()->gte('day', $visitorQuery->createNamedParameter($since, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchOne() ?: 0);

        $eventQuery = $pool->getConnectionForTable('tx_analytics_summary_custom_event')->createQueryBuilder();
        $rows = $eventQuery
            ->selectLiteral('category', 'name', 'SUM(hits) AS hits', 'SUM(unique_visitors) AS unique_visitors')
            ->from('tx_analytics_summary_custom_event')
            ->where(
                $eventQuery->expr()->eq('page_id', $eventQuery->createNamedParameter($pageId, Connection::PARAM_INT)),
                $eventQuery->expr()->gte('day', $eventQuery->createNamedParameter($since, Connection::PARAM_INT))
            )
            ->groupBy('category', 'name')
            ->orderBy('hits', 'DESC')
            ->addOrderBy('category', 'ASC')
            ->addOrderBy('name', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(
            static fn (array $row): array => [
                'category' => (string)$row['category'],
                'name' => (string)$row['name'],
                'hits' => (int)$row['hits'],
                'unique_visitors' => (int)$row['unique_visitors'],
                'share' => $measuredVisitors > 0 ? (int)$row['unique_visitors'] / $measuredVisitors : null,
            ],
            $rows
        );
    }

    /**
     * Custom events of one site (event names of different sites are never merged), most
     * frequent first. Summed over all pages and days of the window.
     *
     * @return list<array{category: string, name: string, hits: int, unique_visitors: int}>
     */
    public function getCustomEventTotalsForSite(string $siteIdentifier, int $days, int $offsetDays = 0): array
    {
        [$from, $to] = $this->periodBounds($days, $offsetDays);
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_custom_event')->createQueryBuilder();
        $rows = $queryBuilder
            ->selectLiteral('category', 'name', 'SUM(hits) AS hits', 'SUM(unique_visitors) AS unique_visitors')
            ->from('tx_analytics_summary_custom_event')
            ->where(
                $queryBuilder->expr()->eq('site_identifier', $queryBuilder->createNamedParameter($siteIdentifier)),
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($from, Connection::PARAM_INT)),
                $queryBuilder->expr()->lt('day', $queryBuilder->createNamedParameter($to, Connection::PARAM_INT))
            )
            ->groupBy('category', 'name')
            ->orderBy('hits', 'DESC')
            ->addOrderBy('category', 'ASC')
            ->addOrderBy('name', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(
            static fn (array $row): array => [
                'category' => (string)$row['category'],
                'name' => (string)$row['name'],
                'hits' => (int)$row['hits'],
                'unique_visitors' => (int)$row['unique_visitors'],
            ],
            $rows
        );
    }

    /**
     * Sum of the daily visitor counts with at least one event (like the other unique-visitor sums).
     */
    public function getVisitorsWithEventForSite(string $siteIdentifier, int $days, int $offsetDays = 0): int
    {
        return $this->sumSiteColumnForPeriod('event_visitors', $siteIdentifier, $days, $offsetDays);
    }

    /**
     * Sum of the daily visitor counts with measurement consent.
     */
    public function getMeasuredVisitorsForSite(string $siteIdentifier, int $days, int $offsetDays = 0): int
    {
        return $this->sumSiteColumnForPeriod('measured_visitors', $siteIdentifier, $days, $offsetDays);
    }

    /**
     * Whether any aggregated custom events exist for one of the sites (any period).
     *
     * @param string[] $siteIdentifiers
     */
    public function hasCustomEventData(array $siteIdentifiers): bool
    {
        if ($siteIdentifiers === []) {
            return false;
        }
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_custom_event')->createQueryBuilder();

        return $queryBuilder
            ->selectLiteral('1')
            ->from('tx_analytics_summary_custom_event')
            ->where($queryBuilder->expr()->in(
                'site_identifier',
                $queryBuilder->createNamedParameter($siteIdentifiers, Connection::PARAM_STR_ARRAY)
            ))
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne() !== false;
    }

    private function sumSiteColumnForPeriod(string $column, string $siteIdentifier, int $days, int $offsetDays): int
    {
        [$from, $to] = $this->periodBounds($days, $offsetDays);
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_site')->createQueryBuilder();

        return (int)($queryBuilder
            ->selectLiteral('SUM(' . $column . ')')
            ->from('tx_analytics_summary_site')
            ->where(
                $queryBuilder->expr()->eq('site_identifier', $queryBuilder->createNamedParameter($siteIdentifier)),
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($from, Connection::PARAM_INT)),
                $queryBuilder->expr()->lt('day', $queryBuilder->createNamedParameter($to, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchOne() ?: 0);
    }

    /**
     * @return array<string, array<string,int>> category => Y-m-d => hits (days without events are absent)
     */
    public function getDailyCustomEventSeriesByCategory(string $siteIdentifier, int $days): array
    {
        [$from, $to] = $this->periodBounds($days, 0);
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_custom_event')->createQueryBuilder();
        $rows = $queryBuilder
            ->selectLiteral('category', 'day', 'SUM(hits) AS hits')
            ->from('tx_analytics_summary_custom_event')
            ->where(
                $queryBuilder->expr()->eq('site_identifier', $queryBuilder->createNamedParameter($siteIdentifier)),
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($from, Connection::PARAM_INT)),
                $queryBuilder->expr()->lt('day', $queryBuilder->createNamedParameter($to, Connection::PARAM_INT))
            )
            ->groupBy('category', 'day')
            ->orderBy('category', 'ASC')
            ->addOrderBy('day', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative();

        $series = [];
        foreach ($rows as $row) {
            $series[(string)$row['category']][(new \DateTimeImmutable('@' . $row['day']))->format('Y-m-d')] = (int)$row['hits'];
        }

        return $series;
    }

    /**
     * Pages on which one event of a site occurred, most hits first. share is the event's unique
     * visitors relative to the page's measured visitors (both summed); null without measured visitors.
     *
     * @param int $limit maximum number of pages (0 = all); an event can occur on every page of a site
     * @return list<array{page_id: int, hits: int, share: ?float}>
     */
    public function getPagesForCustomEvent(string $siteIdentifier, string $category, string $name, int $days, int $limit = 0): array
    {
        [$from, $to] = $this->periodBounds($days, 0);
        $pool = GeneralUtility::makeInstance(ConnectionPool::class);

        $eventQuery = $pool->getConnectionForTable('tx_analytics_summary_custom_event')->createQueryBuilder();
        $eventQuery
            ->selectLiteral('page_id', 'SUM(hits) AS hits', 'SUM(unique_visitors) AS unique_visitors')
            ->from('tx_analytics_summary_custom_event')
            ->where(
                $eventQuery->expr()->eq('site_identifier', $eventQuery->createNamedParameter($siteIdentifier)),
                $eventQuery->expr()->eq('category', $eventQuery->createNamedParameter($category)),
                $eventQuery->expr()->eq('name', $eventQuery->createNamedParameter($name)),
                $eventQuery->expr()->gte('day', $eventQuery->createNamedParameter($from, Connection::PARAM_INT)),
                $eventQuery->expr()->lt('day', $eventQuery->createNamedParameter($to, Connection::PARAM_INT))
            )
            ->groupBy('page_id')
            ->orderBy('hits', 'DESC')
            ->addOrderBy('page_id', 'ASC');
        if ($limit > 0) {
            $eventQuery->setMaxResults($limit);
        }
        $rows = $eventQuery->executeQuery()->fetchAllAssociative();
        if ($rows === []) {
            return [];
        }

        $pageQuery = $pool->getConnectionForTable('tx_analytics_summary_page')->createQueryBuilder();
        $measured = $pageQuery
            ->selectLiteral('page_id', 'SUM(measured_visitors) AS measured_visitors')
            ->from('tx_analytics_summary_page')
            ->where(
                $pageQuery->expr()->eq('site_identifier', $pageQuery->createNamedParameter($siteIdentifier)),
                $pageQuery->expr()->in('page_id', $pageQuery->createNamedParameter(array_map('intval', array_column($rows, 'page_id')), Connection::PARAM_INT_ARRAY)),
                $pageQuery->expr()->gte('day', $pageQuery->createNamedParameter($from, Connection::PARAM_INT)),
                $pageQuery->expr()->lt('day', $pageQuery->createNamedParameter($to, Connection::PARAM_INT))
            )
            ->groupBy('page_id')
            ->executeQuery()
            ->fetchAllKeyValue();

        return array_map(
            static function (array $row) use ($measured): array {
                $visitors = (int)($measured[$row['page_id']] ?? 0);

                return [
                    'page_id' => (int)$row['page_id'],
                    'hits' => (int)$row['hits'],
                    'share' => $visitors > 0 ? (int)$row['unique_visitors'] / $visitors : null,
                ];
            },
            $rows
        );
    }

    /**
     * @return array{0: int, 1: int} first day bucket (inclusive) and end (exclusive) of a window of $days + 1 buckets
     */
    private function periodBounds(int $days, int $offsetDays): array
    {
        $from = $this->daysAgoTimestamp($days) - $offsetDays * 86400;

        return [$from, $from + ($days + 1) * 86400];
    }

    /**
     * @return array<string,int>
     */
    public function getDeviceBreakdownForPage(int $pageId, int $days): array
    {
        return $this->getDimensionBreakdownForPage('tx_analytics_summary_device', 'device_type', $pageId, $days);
    }

    /**
     * @return array<string,int>
     */
    public function getBrowserBreakdownForPage(int $pageId, int $days): array
    {
        return $this->getDimensionBreakdownForPage('tx_analytics_summary_browser', 'browser', $pageId, $days);
    }

    /**
     * @return array<int,int> language_uid => hits
     */
    public function getLanguageBreakdownForPage(int $pageId, int $days): array
    {
        return $this->getDimensionBreakdownForPage('tx_analytics_summary_language', 'language_uid', $pageId, $days);
    }

    /**
     * KPI totals of the period directly before the one covered by the
     * $days-based methods (getPageSummary(), getBounceStatsForPage()), with the
     * same number of day buckets - used for the trend shown on the KPI tiles.
     *
     * @param int $offsetDays the current period is shifted back by this many days (see periodBounds())
     * @return array{pageviews: int, unique_visitors: int, sessions: int, bounces: int, rate: float, from: int, to: int}
     *         from/to are the first and last day bucket (UTC midnight) of the previous period
     */
    public function getPreviousPeriodKpisForPage(int $pageId, int $days, int $offsetDays = 0): array
    {
        [$currentStart] = $this->periodBounds($days, $offsetDays);
        // The current period spans $days + 1 buckets (today included), so the
        // previous one does as well.
        $previousStart = $currentStart - ($days + 1) * 86400;

        $pageQuery = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getConnectionForTable('tx_analytics_summary_page')
            ->createQueryBuilder();
        $pageRow = $pageQuery
            ->selectLiteral('SUM(pageviews) AS pageviews', 'SUM(unique_visitors) AS unique_visitors')
            ->from('tx_analytics_summary_page')
            ->where(
                $pageQuery->expr()->eq('page_id', $pageQuery->createNamedParameter($pageId, Connection::PARAM_INT)),
                $pageQuery->expr()->gte('day', $pageQuery->createNamedParameter($previousStart, Connection::PARAM_INT)),
                $pageQuery->expr()->lt('day', $pageQuery->createNamedParameter($currentStart, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchAssociative();

        $bounceQuery = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getConnectionForTable('tx_analytics_summary_bounce')
            ->createQueryBuilder();
        $bounceRow = $bounceQuery
            ->selectLiteral('SUM(sessions) AS sessions', 'SUM(bounces) AS bounces')
            ->from('tx_analytics_summary_bounce')
            ->where(
                $bounceQuery->expr()->eq('page_id', $bounceQuery->createNamedParameter($pageId, Connection::PARAM_INT)),
                $bounceQuery->expr()->gte('day', $bounceQuery->createNamedParameter($previousStart, Connection::PARAM_INT)),
                $bounceQuery->expr()->lt('day', $bounceQuery->createNamedParameter($currentStart, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchAssociative();

        $sessions = (int)($bounceRow['sessions'] ?? 0);
        $bounces = (int)($bounceRow['bounces'] ?? 0);

        return [
            'pageviews' => (int)($pageRow['pageviews'] ?? 0),
            'unique_visitors' => (int)($pageRow['unique_visitors'] ?? 0),
            'sessions' => $sessions,
            'bounces' => $bounces,
            'rate' => $sessions > 0 ? round($bounces / $sessions * 100, 1) : 0.0,
            'from' => $previousStart,
            'to' => $currentStart - 86400,
        ];
    }

    /**
     * @param int $offsetDays shifts the period back by this many days (see periodBounds())
     * @return array{sessions: int, bounces: int, rate: float} rate is a percentage (0-100), rounded to one decimal
     */
    public function getBounceStatsForPage(int $pageId, int $days, int $offsetDays = 0): array
    {
        [$from, $to] = $this->periodBounds($days, $offsetDays);
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_bounce');
        $queryBuilder = $connection->createQueryBuilder();

        $row = $queryBuilder
            ->selectLiteral('SUM(sessions) AS sessions', 'SUM(bounces) AS bounces')
            ->from('tx_analytics_summary_bounce')
            ->where(
                $queryBuilder->expr()->eq('page_id', $queryBuilder->createNamedParameter($pageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($from, Connection::PARAM_INT)),
                $queryBuilder->expr()->lt('day', $queryBuilder->createNamedParameter($to, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchAssociative();

        $sessions = (int)($row['sessions'] ?? 0);
        $bounces = (int)($row['bounces'] ?? 0);

        return [
            'sessions' => $sessions,
            'bounces' => $bounces,
            'rate' => $sessions > 0 ? round($bounces / $sessions * 100, 1) : 0.0,
        ];
    }

    /**
     * @return array<string,int>
     */
    public function getReferrerTypeBreakdownForPage(int $pageId, int $days): array
    {
        $since = $this->daysAgoTimestamp($days);
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_referrer');
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->selectLiteral('referrer_type', 'SUM(hits) AS hits')
            ->from('tx_analytics_summary_referrer')
            ->where(
                $queryBuilder->expr()->eq('page_id', $queryBuilder->createNamedParameter($pageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($since, Connection::PARAM_INT))
            )
            ->groupBy('referrer_type')
            ->executeQuery()
            ->fetchAllAssociative();

        $breakdown = [];
        foreach ($rows as $row) {
            $breakdown[$row['referrer_type']] = (int)$row['hits'];
        }

        return $breakdown;
    }

    /**
     * @return array{new: int, returning: int}
     */
    public function getVisitorTypeBreakdownForPage(int $pageId, int $days): array
    {
        $breakdown = ['new' => 0, 'returning' => 0];

        $since = $this->daysAgoTimestamp($days);
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_visitor_type');
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->selectLiteral('visitor_type', 'SUM(hits) AS hits')
            ->from('tx_analytics_summary_visitor_type')
            ->where(
                $queryBuilder->expr()->eq('page_id', $queryBuilder->createNamedParameter($pageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($since, Connection::PARAM_INT))
            )
            ->groupBy('visitor_type')
            ->executeQuery()
            ->fetchAllAssociative();

        foreach ($rows as $row) {
            $breakdown[$row['visitor_type']] = (int)$row['hits'];
        }

        return $breakdown;
    }

    /**
     * @return array<int, array{referrer_host: string, hits: int}>
     */
    public function getTopReferrerHostsForPage(int $pageId, int $days, int $limit = 5): array
    {
        $since = $this->daysAgoTimestamp($days);
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_referrer');
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->selectLiteral('referrer_host', 'SUM(hits) AS hits')
            ->from('tx_analytics_summary_referrer')
            ->where(
                $queryBuilder->expr()->eq('page_id', $queryBuilder->createNamedParameter($pageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($since, Connection::PARAM_INT)),
                $queryBuilder->expr()->isNotNull('referrer_host'),
                // Clicks from the own site are navigation, not a referring domain.
                $queryBuilder->expr()->neq('referrer_type', $queryBuilder->createNamedParameter('internal'))
            )
            ->groupBy('referrer_host')
            ->orderBy('hits', 'DESC')
            ->setMaxResults($limit)
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(
            static function (array $row): array {
                return ['referrer_host' => (string)$row['referrer_host'], 'hits' => (int)$row['hits']];
            },
            $rows
        );
    }

    /**
     * @return array<int,int> to_page_id (0 = Sitzung endet hier) => hits
     */
    public function getNextPageHitsForPage(int $pageId, int $days): array
    {
        $since = $this->daysAgoTimestamp($days);
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_transition');
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->selectLiteral('to_page_id', 'SUM(hits) AS hits')
            ->from('tx_analytics_summary_transition')
            ->where(
                $queryBuilder->expr()->eq('from_page_id', $queryBuilder->createNamedParameter($pageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($since, Connection::PARAM_INT))
            )
            ->groupBy('to_page_id')
            ->executeQuery()
            ->fetchAllAssociative();

        $map = [];
        foreach ($rows as $row) {
            $map[(int)$row['to_page_id']] = (int)$row['hits'];
        }

        return $map;
    }

    /**
     * @return array{clicks:int, impressions:int, ctr:float, position:float}
     */
    public function getSearchConsoleSummaryForPage(int $pageId, int $days, int $offsetDays = 0): array
    {
        [$from, $to] = $this->periodBounds($days, $offsetDays);

        return $this->getSearchConsoleSummaryForPageInRange($pageId, $from, $to);
    }

    /**
     * @param int $from first day bucket (inclusive)
     * @param int $to end day bucket (exclusive)
     * @return array{clicks:int, impressions:int, ctr:float, position:float}
     */
    public function getSearchConsoleSummaryForPageInRange(int $pageId, int $from, int $to): array
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_gsc_page');
        $queryBuilder = $connection->createQueryBuilder();

        $row = $queryBuilder
            ->selectLiteral('SUM(clicks) AS clicks', 'SUM(impressions) AS impressions', 'SUM(position_sum) AS position_sum')
            ->from('tx_analytics_gsc_page')
            ->where(
                $queryBuilder->expr()->eq('page_id', $queryBuilder->createNamedParameter($pageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($from, Connection::PARAM_INT)),
                $queryBuilder->expr()->lt('day', $queryBuilder->createNamedParameter($to, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchAssociative();

        $clicks = (int)($row['clicks'] ?? 0);
        $impressions = (int)($row['impressions'] ?? 0);
        $positionSum = (float)($row['position_sum'] ?? 0);

        return [
            'clicks' => $clicks,
            'impressions' => $impressions,
            'ctr' => $impressions > 0 ? $clicks / $impressions : 0.0,
            'position' => $impressions > 0 ? $positionSum / $impressions : 0.0,
        ];
    }

    /**
     * Latest day with Search Console data of the site(s) the page belongs to. Google's data lags
     * 2-3 days, so this is usually not today; null if the page never had Search Console data.
     */
    public function getLatestSearchConsoleDayForPage(int $pageId): ?int
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_gsc_page');
        $sites = $connection->executeQuery(
            'SELECT DISTINCT site_identifier FROM tx_analytics_gsc_page WHERE page_id = :page',
            ['page' => $pageId],
            ['page' => Connection::PARAM_INT]
        )->fetchFirstColumn();
        if ($sites === []) {
            return null;
        }
        $latest = $connection->executeQuery(
            'SELECT MAX(day) FROM tx_analytics_gsc_page WHERE site_identifier IN (:sites)',
            ['sites' => $sites],
            ['sites' => Connection::PARAM_STR_ARRAY]
        )->fetchOne();

        return $latest === null || $latest === false ? null : (int)$latest;
    }

    /**
     * @return array<int, array{query:string, clicks:int, impressions:int, ctr:float, position:float}>
     */
    public function getTopSearchQueriesForPage(int $pageId, int $days, int $limit = 10): array
    {
        $since = $this->daysAgoTimestamp($days);
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_gsc_query');
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->selectLiteral(
                'query',
                'SUM(clicks) AS clicks',
                'SUM(impressions) AS impressions',
                'SUM(position_sum) AS position_sum'
            )
            ->from('tx_analytics_gsc_query')
            ->where(
                $queryBuilder->expr()->eq('page_id', $queryBuilder->createNamedParameter($pageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($since, Connection::PARAM_INT))
            )
            ->groupBy('query')
            ->orderBy('clicks', 'DESC')
            ->setMaxResults($limit)
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(
            static function (array $row): array {
                $clicks = (int)$row['clicks'];
                $impressions = (int)$row['impressions'];
                $positionSum = (float)$row['position_sum'];

                return [
                    'query' => (string)$row['query'],
                    'clicks' => $clicks,
                    'impressions' => $impressions,
                    'ctr' => $impressions > 0 ? $clicks / $impressions : 0.0,
                    'position' => $impressions > 0 ? $positionSum / $impressions : 0.0,
                ];
            },
            $rows
        );
    }

    /**
     * Site-wide daily clicks/impressions time series, summed across the
     * per-device rows in tx_analytics_gsc_site (the dashboard doesn't care
     * about the device breakdown, only the daily total).
     *
     * @param string[] $siteIdentifiers
     * @return array<string, array{clicks:int, impressions:int}> keyed by 'Y-m-d'
     */
    public function getSearchConsoleDailySeriesForSites(array $siteIdentifiers, int $days): array
    {
        if ($siteIdentifiers === []) {
            return [];
        }

        $since = $this->daysAgoTimestamp($days);
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_gsc_site');
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->selectLiteral('day', 'SUM(clicks) AS clicks', 'SUM(impressions) AS impressions')
            ->from('tx_analytics_gsc_site')
            ->where(
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($since, Connection::PARAM_INT)),
                $queryBuilder->expr()->in('site_identifier', $queryBuilder->createNamedParameter($siteIdentifiers, Connection::PARAM_STR_ARRAY))
            )
            ->groupBy('day')
            ->orderBy('day', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative();

        $series = [];
        foreach ($rows as $row) {
            $series[(new \DateTimeImmutable('@' . $row['day']))->format('Y-m-d')] = [
                'clicks' => (int)$row['clicks'],
                'impressions' => (int)$row['impressions'],
            ];
        }

        return $series;
    }

    /**
     * Site-wide top search queries - the Task 8 per-page equivalent
     * (getTopSearchQueriesForPage()) filters tx_analytics_gsc_query by a
     * single page_id; this filters by page_id = 0 instead, the sentinel the
     * import pipeline uses for the site-wide (not-per-page) query rows in
     * the same table, so the two must never be confused.
     *
     * @param string[] $siteIdentifiers
     * @return array<int, array{query:string, clicks:int, impressions:int, ctr:float, position:float}>
     */
    public function getTopSearchQueriesSiteWide(array $siteIdentifiers, int $days, int $limit = 10): array
    {
        if ($siteIdentifiers === []) {
            return [];
        }

        $since = $this->daysAgoTimestamp($days);
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_gsc_query');
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->selectLiteral(
                'query',
                'SUM(clicks) AS clicks',
                'SUM(impressions) AS impressions',
                'SUM(position_sum) AS position_sum'
            )
            ->from('tx_analytics_gsc_query')
            ->where(
                $queryBuilder->expr()->eq('page_id', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($since, Connection::PARAM_INT)),
                $queryBuilder->expr()->in('site_identifier', $queryBuilder->createNamedParameter($siteIdentifiers, Connection::PARAM_STR_ARRAY))
            )
            ->groupBy('query')
            ->orderBy('clicks', 'DESC')
            ->setMaxResults($limit)
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(
            static function (array $row): array {
                $clicks = (int)$row['clicks'];
                $impressions = (int)$row['impressions'];
                $positionSum = (float)$row['position_sum'];

                return [
                    'query' => (string)$row['query'],
                    'clicks' => $clicks,
                    'impressions' => $impressions,
                    'ctr' => $impressions > 0 ? $clicks / $impressions : 0.0,
                    'position' => $impressions > 0 ? $positionSum / $impressions : 0.0,
                ];
            },
            $rows
        );
    }

    /**
     * Site-wide per-page Search Console stats, grouped by page_id, used by
     * the "opportunities" dashboard widget to find pages with many
     * impressions but low CTR/mid ranking position.
     *
     * @param string[] $siteIdentifiers
     * @return array<int, array{page_id:int, impressions:int, clicks:int, ctr:float, position:float}>
     */
    public function getSearchConsolePageStatsSiteWide(array $siteIdentifiers, int $days): array
    {
        if ($siteIdentifiers === []) {
            return [];
        }

        $since = $this->daysAgoTimestamp($days);
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_gsc_page');
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->selectLiteral(
                'page_id',
                'SUM(clicks) AS clicks',
                'SUM(impressions) AS impressions',
                'SUM(position_sum) AS position_sum'
            )
            ->from('tx_analytics_gsc_page')
            ->where(
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($since, Connection::PARAM_INT)),
                $queryBuilder->expr()->in('site_identifier', $queryBuilder->createNamedParameter($siteIdentifiers, Connection::PARAM_STR_ARRAY))
            )
            ->groupBy('page_id')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(
            static function (array $row): array {
                $clicks = (int)$row['clicks'];
                $impressions = (int)$row['impressions'];
                $positionSum = (float)$row['position_sum'];

                return [
                    'page_id' => (int)$row['page_id'],
                    'clicks' => $clicks,
                    'impressions' => $impressions,
                    'ctr' => $impressions > 0 ? $clicks / $impressions : 0.0,
                    'position' => $impressions > 0 ? $positionSum / $impressions : 0.0,
                ];
            },
            $rows
        );
    }

    /**
     * @return array<string,int>
     */
    public function getDailyPageviewsSeriesForPage(int $pageId, int $days): array
    {
        $since = $this->daysAgoTimestamp($days);
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_page');
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->selectLiteral('day', 'SUM(pageviews) AS pageviews')
            ->from('tx_analytics_summary_page')
            ->where(
                $queryBuilder->expr()->eq('page_id', $queryBuilder->createNamedParameter($pageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($since, Connection::PARAM_INT))
            )
            ->groupBy('day')
            ->orderBy('day', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative();

        $series = [];
        foreach ($rows as $row) {
            $series[(new \DateTimeImmutable('@' . $row['day']))->format('Y-m-d')] = (int)$row['pageviews'];
        }

        return $series;
    }

    /**
     * Daily pageviews and unique visitors of one page (all languages and content items summed),
     * with one entry per day from $days days ago up to today - days without data are 0.
     *
     * @return array{labels: list<string>, pageviews: list<int>, visitors: list<int>} labels are Y-m-d (UTC day buckets)
     */
    public function getDailySeriesForPage(int $pageId, int $days): array
    {
        $since = $this->daysAgoTimestamp($days);
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getConnectionForTable('tx_analytics_summary_page')
            ->createQueryBuilder();

        $rows = $queryBuilder
            ->selectLiteral('day', 'SUM(pageviews) AS pageviews', 'SUM(unique_visitors) AS unique_visitors')
            ->from('tx_analytics_summary_page')
            ->where(
                $queryBuilder->expr()->eq('page_id', $queryBuilder->createNamedParameter($pageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($since, Connection::PARAM_INT))
            )
            ->groupBy('day')
            ->executeQuery()
            ->fetchAllAssociative();

        $byDay = [];
        foreach ($rows as $row) {
            $byDay[(int)$row['day']] = $row;
        }

        $series = ['labels' => [], 'pageviews' => [], 'visitors' => []];
        for ($day = $since, $i = 0; $i <= $days; $i++, $day += 86400) {
            $series['labels'][] = gmdate('Y-m-d', $day);
            $series['pageviews'][] = (int)($byDay[$day]['pageviews'] ?? 0);
            $series['visitors'][] = (int)($byDay[$day]['unique_visitors'] ?? 0);
        }

        return $series;
    }

    /**
     * @param int[] $pageIds
     * @return array<int,int> page_id => pageviews, only for page IDs that actually have data
     */
    public function getPageviewsForPageIds(array $pageIds, int $days): array
    {
        if ($pageIds === []) {
            return [];
        }

        $since = $this->daysAgoTimestamp($days);
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_page');
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->selectLiteral('page_id', 'SUM(pageviews) AS pageviews')
            ->from('tx_analytics_summary_page')
            ->where(
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($since, Connection::PARAM_INT)),
                $queryBuilder->expr()->in('page_id', $queryBuilder->createNamedParameter($pageIds, Connection::PARAM_INT_ARRAY))
            )
            ->groupBy('page_id')
            ->executeQuery()
            ->fetchAllAssociative();

        $map = [];
        foreach ($rows as $row) {
            $map[(int)$row['page_id']] = (int)$row['pageviews'];
        }

        return $map;
    }

    /**
     * @param string[] $siteIdentifiers
     * @return array<string,int> 'Y-m-d' => pageviews
     */
    public function getDailyPageviewsSeriesForRange(array $siteIdentifiers, int $fromDay, int $toDay): array
    {
        if ($siteIdentifiers === []) {
            return [];
        }

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_site');
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->selectLiteral('day', 'SUM(pageviews) AS pageviews')
            ->from('tx_analytics_summary_site')
            ->where(
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($fromDay, Connection::PARAM_INT)),
                $queryBuilder->expr()->lte('day', $queryBuilder->createNamedParameter($toDay, Connection::PARAM_INT)),
                $queryBuilder->expr()->in('site_identifier', $queryBuilder->createNamedParameter($siteIdentifiers, Connection::PARAM_STR_ARRAY))
            )
            ->groupBy('day')
            ->orderBy('day', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative();

        $series = [];
        foreach ($rows as $row) {
            $series[(new \DateTimeImmutable('@' . $row['day']))->format('Y-m-d')] = (int)$row['pageviews'];
        }

        return $series;
    }

    /**
     * @param string[] $siteIdentifiers
     * @return array<int, array{page_id: int, pageviews: int}>
     */
    public function getTopPagesForRange(array $siteIdentifiers, int $fromDay, int $toDay, int $limit): array
    {
        if ($siteIdentifiers === []) {
            return [];
        }

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_page');
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->selectLiteral('page_id', 'SUM(pageviews) AS pageviews')
            ->from('tx_analytics_summary_page')
            ->where(
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($fromDay, Connection::PARAM_INT)),
                $queryBuilder->expr()->lte('day', $queryBuilder->createNamedParameter($toDay, Connection::PARAM_INT)),
                $queryBuilder->expr()->in('site_identifier', $queryBuilder->createNamedParameter($siteIdentifiers, Connection::PARAM_STR_ARRAY))
            )
            ->groupBy('page_id')
            ->orderBy('pageviews', 'DESC')
            ->setMaxResults($limit)
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(
            static function (array $row): array {
                return ['page_id' => (int)$row['page_id'], 'pageviews' => (int)$row['pageviews']];
            },
            $rows
        );
    }

    /**
     * @param string[] $siteIdentifiers
     * @return array<int,int> page_id => pageviews
     */
    public function getPageviewsByPageForRange(array $siteIdentifiers, int $fromDay, int $toDay): array
    {
        if ($siteIdentifiers === []) {
            return [];
        }

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_page');
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->selectLiteral('page_id', 'SUM(pageviews) AS pageviews')
            ->from('tx_analytics_summary_page')
            ->where(
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($fromDay, Connection::PARAM_INT)),
                $queryBuilder->expr()->lte('day', $queryBuilder->createNamedParameter($toDay, Connection::PARAM_INT)),
                $queryBuilder->expr()->in('site_identifier', $queryBuilder->createNamedParameter($siteIdentifiers, Connection::PARAM_STR_ARRAY))
            )
            ->groupBy('page_id')
            ->executeQuery()
            ->fetchAllAssociative();

        $map = [];
        foreach ($rows as $row) {
            $map[(int)$row['page_id']] = (int)$row['pageviews'];
        }

        return $map;
    }

    /**
     * @param string[] $siteIdentifiers
     */
    public function getTotalUniqueVisitorsForRange(array $siteIdentifiers, int $fromDay, int $toDay): int
    {
        if ($siteIdentifiers === []) {
            return 0;
        }

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_site');
        $queryBuilder = $connection->createQueryBuilder();

        $value = $queryBuilder
            ->selectLiteral('SUM(unique_visitors) AS total')
            ->from('tx_analytics_summary_site')
            ->where(
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($fromDay, Connection::PARAM_INT)),
                $queryBuilder->expr()->lte('day', $queryBuilder->createNamedParameter($toDay, Connection::PARAM_INT)),
                $queryBuilder->expr()->in('site_identifier', $queryBuilder->createNamedParameter($siteIdentifiers, Connection::PARAM_STR_ARRAY))
            )
            ->executeQuery()
            ->fetchOne();

        return (int)($value ?? 0);
    }

    /**
     * @param string[] $siteIdentifiers
     */
    public function getEarliestAggregatedDay(array $siteIdentifiers): ?int
    {
        if ($siteIdentifiers === []) {
            return null;
        }

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_site');
        $queryBuilder = $connection->createQueryBuilder();

        $value = $queryBuilder
            ->selectLiteral('MIN(day) AS earliest')
            ->from('tx_analytics_summary_site')
            ->where(
                $queryBuilder->expr()->in('site_identifier', $queryBuilder->createNamedParameter($siteIdentifiers, Connection::PARAM_STR_ARRAY))
            )
            ->executeQuery()
            ->fetchOne();

        return $value !== null ? (int)$value : null;
    }

    /**
     * @param string[] $siteIdentifiers
     * @return array<string,int>
     */
    private function getDimensionBreakdownForSites(string $table, string $column, array $siteIdentifiers, int $days): array
    {
        if ($siteIdentifiers === []) {
            return [];
        }

        $since = $this->daysAgoTimestamp($days);
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable($table);
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->selectLiteral($column, 'SUM(hits) AS hits')
            ->from($table)
            ->where(
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($since, Connection::PARAM_INT)),
                $queryBuilder->expr()->in('site_identifier', $queryBuilder->createNamedParameter($siteIdentifiers, Connection::PARAM_STR_ARRAY))
            )
            ->groupBy($column)
            ->executeQuery()
            ->fetchAllAssociative();

        $breakdown = [];
        foreach ($rows as $row) {
            $breakdown[$row[$column]] = (int)$row['hits'];
        }

        return $breakdown;
    }

    /**
     * @return array<string,int>
     */
    private function getDimensionBreakdownForPage(string $table, string $column, int $pageId, int $days): array
    {
        $since = $this->daysAgoTimestamp($days);
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable($table);
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->selectLiteral($column, 'SUM(hits) AS hits')
            ->from($table)
            ->where(
                $queryBuilder->expr()->eq('page_id', $queryBuilder->createNamedParameter($pageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($since, Connection::PARAM_INT))
            )
            ->groupBy($column)
            ->executeQuery()
            ->fetchAllAssociative();

        $breakdown = [];
        foreach ($rows as $row) {
            $breakdown[$row[$column]] = (int)$row['hits'];
        }

        return $breakdown;
    }

    private function sumSiteSummaryColumnForSites(string $column, array $siteIdentifiers, int $sinceDaysAgo): int
    {
        if ($siteIdentifiers === []) {
            return 0;
        }

        $since = $this->daysAgoTimestamp($sinceDaysAgo);
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_site');
        $queryBuilder = $connection->createQueryBuilder();

        $value = $queryBuilder
            ->selectLiteral('SUM(' . $column . ') AS total')
            ->from('tx_analytics_summary_site')
            ->where(
                $queryBuilder->expr()->gte('day', $queryBuilder->createNamedParameter($since, Connection::PARAM_INT)),
                $queryBuilder->expr()->in('site_identifier', $queryBuilder->createNamedParameter($siteIdentifiers, Connection::PARAM_STR_ARRAY))
            )
            ->executeQuery()
            ->fetchOne();

        return (int)($value ?? 0);
    }

    private function daysAgoTimestamp(int $days): int
    {
        return (intdiv(time(), 86400) - $days) * 86400;
    }

    public function getDaysNeedingAggregation(string $siteIdentifier): array
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_event');

        // ORDER BY day ASC is load-bearing, not cosmetic: rebuildVisitorTypeStatsForDay()
        // (via determineVisitorTypesAndRecordSeen()) requires days to be aggregated
        // in ascending chronological order to correctly classify 'new' vs
        // 'returning' visitors. See that method's docblock for why.
        $rows = $connection->executeQuery(
            'SELECT DISTINCT (request_time - (request_time % 86400)) AS day FROM tx_analytics_event WHERE site_identifier = :site ORDER BY day ASC',
            ['site' => $siteIdentifier]
        )->fetchFirstColumn();

        return array_map('intval', $rows);
    }

    public function rebuildDay(int $day, string $siteIdentifier): void
    {
        // All summary tables of the day are replaced in one transaction: if a
        // later step fails, the day keeps its previous, complete state instead
        // of ending up half-rebuilt (and the cumulative visitor_seen table
        // stays consistent with it).
        GeneralUtility::makeInstance(ConnectionPool::class)
            ->getConnectionForTable('tx_analytics_event')
            ->transactional(function () use ($day, $siteIdentifier): void {
                $this->rebuildDayInCurrentTransaction($day, $siteIdentifier);
            });
    }

    /**
     * Stores in every page row of the day the most frequent url_path of the raw
     * events of that row (ties: alphabetically smallest). Returns the number of
     * changed rows.
     */
    public function fillUrlPaths(int $day, string $siteIdentifier): int
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_page');

        return (int)$connection->executeStatement(
            'UPDATE tx_analytics_summary_page s
             SET s.url_path = COALESCE((
                SELECT e.url_path FROM tx_analytics_event e
                WHERE e.site_identifier = :site AND e.request_time BETWEEN :start AND :end AND e.is_bot = 0
                    AND e.page_id = s.page_id AND e.language_uid = s.language_uid
                    AND e.content_namespace <=> s.content_namespace AND e.content_identifier <=> s.content_identifier
                GROUP BY e.url_path
                ORDER BY COUNT(*) DESC, e.url_path ASC
                LIMIT 1
             ), s.url_path)
             WHERE s.day = :day AND s.site_identifier = :site',
            ['day' => $day, 'site' => $siteIdentifier, 'start' => $day, 'end' => $day + 86399]
        );
    }

    private function rebuildDayInCurrentTransaction(int $day, string $siteIdentifier): void
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_event');
        $dayStart = $day;
        $dayEnd = $day + 86399;
        $params = ['day' => $day, 'site' => $siteIdentifier, 'start' => $dayStart, 'end' => $dayEnd];

        $connection->executeStatement(
            'DELETE FROM tx_analytics_summary_page WHERE day = :day AND site_identifier = :site',
            ['day' => $day, 'site' => $siteIdentifier]
        );
        $connection->executeStatement(
            'INSERT INTO tx_analytics_summary_page
                (day, site_identifier, page_id, language_uid, content_namespace, content_identifier, pageviews, unique_visitors,
                engaged_views, engaged_ms_sum, scroll_25, scroll_50, scroll_75, scroll_100, measured_visitors)
             SELECT :day, :site, page_id, language_uid, content_namespace, content_identifier,
                COUNT(*), COUNT(DISTINCT visitor_hash),
                COUNT(engaged_ms), COALESCE(SUM(engaged_ms), 0),
                COALESCE(SUM(max_scroll >= 25), 0), COALESCE(SUM(max_scroll >= 50), 0),
                COALESCE(SUM(max_scroll >= 75), 0), COALESCE(SUM(max_scroll >= 100), 0),
                COUNT(DISTINCT CASE WHEN beacon_matched = 1 THEN visitor_hash END)
             FROM tx_analytics_event
             WHERE site_identifier = :site AND request_time BETWEEN :start AND :end AND is_bot = 0
             GROUP BY page_id, language_uid, content_namespace, content_identifier',
            $params
        );
        $this->fillUrlPaths($day, $siteIdentifier);

        $connection->executeStatement(
            'DELETE FROM tx_analytics_summary_referrer WHERE day = :day AND site_identifier = :site',
            ['day' => $day, 'site' => $siteIdentifier]
        );
        $connection->executeStatement(
            'INSERT INTO tx_analytics_summary_referrer (day, site_identifier, page_id, referrer_type, referrer_host, hits)
             SELECT :day, :site, page_id, referrer_type, referrer_host, COUNT(*)
             FROM tx_analytics_event
             WHERE site_identifier = :site AND request_time BETWEEN :start AND :end AND is_bot = 0
             GROUP BY page_id, referrer_type, referrer_host',
            $params
        );

        $connection->executeStatement(
            'DELETE FROM tx_analytics_summary_device WHERE day = :day AND site_identifier = :site',
            ['day' => $day, 'site' => $siteIdentifier]
        );
        $connection->executeStatement(
            'INSERT INTO tx_analytics_summary_device (day, site_identifier, page_id, device_type, hits)
             SELECT :day, :site, page_id, device_type, COUNT(*)
             FROM tx_analytics_event
             WHERE site_identifier = :site AND request_time BETWEEN :start AND :end AND is_bot = 0
             GROUP BY page_id, device_type',
            $params
        );

        $connection->executeStatement(
            'DELETE FROM tx_analytics_summary_browser WHERE day = :day AND site_identifier = :site',
            ['day' => $day, 'site' => $siteIdentifier]
        );
        $connection->executeStatement(
            'INSERT INTO tx_analytics_summary_browser (day, site_identifier, page_id, browser, hits)
             SELECT :day, :site, page_id, browser, COUNT(*)
             FROM tx_analytics_event
             WHERE site_identifier = :site AND request_time BETWEEN :start AND :end AND is_bot = 0
             GROUP BY page_id, browser',
            $params
        );

        $connection->executeStatement(
            'DELETE FROM tx_analytics_summary_language WHERE day = :day AND site_identifier = :site',
            ['day' => $day, 'site' => $siteIdentifier]
        );
        $connection->executeStatement(
            'INSERT INTO tx_analytics_summary_language (day, site_identifier, page_id, language_uid, hits)
             SELECT :day, :site, page_id, language_uid, COUNT(*)
             FROM tx_analytics_event
             WHERE site_identifier = :site AND request_time BETWEEN :start AND :end AND is_bot = 0
             GROUP BY page_id, language_uid',
            $params
        );

        $connection->executeStatement(
            'DELETE FROM tx_analytics_summary_site WHERE day = :day AND site_identifier = :site',
            ['day' => $day, 'site' => $siteIdentifier]
        );
        $connection->executeStatement(
            'INSERT INTO tx_analytics_summary_site
                (day, site_identifier, pageviews, unique_visitors, measured_visitors, engaged_views, event_visitors)
             SELECT :day, site_identifier, COUNT(*), COUNT(DISTINCT visitor_hash),
                COUNT(DISTINCT CASE WHEN beacon_matched = 1 THEN visitor_hash END),
                COUNT(engaged_ms),
                COUNT(DISTINCT CASE WHEN EXISTS (SELECT 1 FROM tx_analytics_custom_event ce WHERE ce.event_uid = tx_analytics_event.uid) THEN visitor_hash END)
             FROM tx_analytics_event
             WHERE site_identifier = :site AND request_time BETWEEN :start AND :end AND is_bot = 0
             GROUP BY site_identifier',
            $params
        );

        $connection->executeStatement(
            'DELETE FROM tx_analytics_summary_traffic WHERE day = :day AND site_identifier = :site',
            ['day' => $day, 'site' => $siteIdentifier]
        );
        $connection->executeStatement(
            'INSERT INTO tx_analytics_summary_traffic (day, site_identifier, page_id, is_bot, hits)
             SELECT :day, :site, page_id, is_bot, COUNT(*)
             FROM tx_analytics_event
             WHERE site_identifier = :site AND request_time BETWEEN :start AND :end
             GROUP BY page_id, is_bot',
            $params
        );

        $connection->executeStatement(
            'DELETE FROM tx_analytics_summary_custom_event WHERE day = :day AND site_identifier = :site',
            ['day' => $day, 'site' => $siteIdentifier]
        );
        $connection->executeStatement(
            'INSERT INTO tx_analytics_summary_custom_event
                (day, site_identifier, page_id, category, name, hits, unique_visitors)
             SELECT :day, :site, e.page_id, ce.category, ce.name, COUNT(*), COUNT(DISTINCT e.visitor_hash)
             FROM tx_analytics_custom_event ce
             JOIN tx_analytics_event e ON e.uid = ce.event_uid
             WHERE e.site_identifier = :site AND e.request_time BETWEEN :start AND :end AND e.is_bot = 0
             GROUP BY e.page_id, ce.category, ce.name',
            $params
        );

        $events = $this->fetchNonBotEventsForDay($siteIdentifier, $dayStart, $dayEnd);
        $this->rebuildEngagementMediansForDay($day, $siteIdentifier, $dayStart, $dayEnd);
        $this->rebuildTransitionsForDay($day, $siteIdentifier, $events);
        $this->rebuildBounceStatsForDay($day, $siteIdentifier, $events);
        $this->rebuildVisitorTypeStatsForDay($day, $siteIdentifier, $dayStart, $dayEnd);
    }

    /**
     * Not expressible as a single SQL statement like the aggregations above:
     * turning per-visitor events into "from this page, visitors next went to
     * that page" pairs needs the events ordered per visitor, which would
     * require a SQL window function (LAG()) - not available on MySQL 5.7,
     * which some shared hosting setups may still be running. Done in PHP
     * instead via PageTransitionAggregator.
     *
     * @return array<int, array{visitor_hash: string, page_id: int, request_time: int, engaged_ms: ?int, max_scroll: ?int}>
     */
    private function fetchNonBotEventsForDay(string $siteIdentifier, int $dayStart, int $dayEnd): array
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_event');
        $queryBuilder = $connection->createQueryBuilder();

        $events = $queryBuilder
            ->selectLiteral('visitor_hash', 'page_id', 'request_time', 'engaged_ms', 'max_scroll')
            ->from('tx_analytics_event')
            ->where(
                $queryBuilder->expr()->eq('site_identifier', $queryBuilder->createNamedParameter($siteIdentifier)),
                $queryBuilder->expr()->gte('request_time', $queryBuilder->createNamedParameter($dayStart, Connection::PARAM_INT)),
                $queryBuilder->expr()->lte('request_time', $queryBuilder->createNamedParameter($dayEnd, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('is_bot', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(
            static function (array $row): array {
                return [
                    'visitor_hash' => (string)$row['visitor_hash'],
                    'page_id' => (int)$row['page_id'],
                    'request_time' => (int)$row['request_time'],
                    'engaged_ms' => $row['engaged_ms'] === null ? null : (int)$row['engaged_ms'],
                    'max_scroll' => $row['max_scroll'] === null ? null : (int)$row['max_scroll'],
                ];
            },
            $events
        );
    }

    /**
     * @param array<int, array{visitor_hash: string, page_id: int, request_time: int}> $events
     */
    private function rebuildTransitionsForDay(int $day, string $siteIdentifier, array $events): void
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_event');
        $transitions = $this->pageTransitionAggregator->buildTransitions($events);

        $connection->executeStatement(
            'DELETE FROM tx_analytics_summary_transition WHERE day = :day AND site_identifier = :site',
            ['day' => $day, 'site' => $siteIdentifier]
        );

        foreach ($transitions as $transition) {
            $connection->insert('tx_analytics_summary_transition', [
                'day' => $day,
                'site_identifier' => $siteIdentifier,
                'from_page_id' => $transition['from_page_id'],
                'to_page_id' => $transition['to_page_id'],
                'hits' => $transition['hits'],
            ]);
        }
    }

    /**
     * @param array<int, array{visitor_hash: string, page_id: int, request_time: int}> $events
     */
    private function rebuildBounceStatsForDay(int $day, string $siteIdentifier, array $events): void
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_event');
        $entryPageStats = $this->pageTransitionAggregator->buildEntryPageStats($events);

        $connection->executeStatement(
            'DELETE FROM tx_analytics_summary_bounce WHERE day = :day AND site_identifier = :site',
            ['day' => $day, 'site' => $siteIdentifier]
        );

        foreach ($entryPageStats as $pageId => $stats) {
            $connection->insert('tx_analytics_summary_bounce', [
                'day' => $day,
                'site_identifier' => $siteIdentifier,
                'page_id' => $pageId,
                'sessions' => $stats['sessions'],
                'bounces' => $stats['bounces'],
                'sessions_measured' => $stats['sessions_measured'],
                'bounces_measured' => $stats['bounces_measured'],
                'bounces_engaged' => $stats['bounces_engaged'],
            ]);
        }
    }

    /**
     * Median of engaged_ms per summary_page group, computed in PHP (no window
     * functions on MySQL 5.7). Even count: floored mean of the two middle values.
     */
    private function rebuildEngagementMediansForDay(int $day, string $siteIdentifier, int $dayStart, int $dayEnd): void
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_event');
        $rows = $connection->executeQuery(
            'SELECT page_id, language_uid, content_namespace, content_identifier, engaged_ms
             FROM tx_analytics_event
             WHERE site_identifier = :site AND request_time BETWEEN :start AND :end AND is_bot = 0 AND engaged_ms IS NOT NULL
             ORDER BY engaged_ms',
            ['site' => $siteIdentifier, 'start' => $dayStart, 'end' => $dayEnd]
        )->fetchAllAssociative();

        $groups = [];
        foreach ($rows as $row) {
            $key = json_encode([(int)$row['page_id'], (int)$row['language_uid'], $row['content_namespace'], $row['content_identifier']]);
            $groups[$key][] = (int)$row['engaged_ms'];
        }

        foreach ($groups as $key => $values) {
            [$pageId, $languageUid, $namespace, $identifier] = json_decode((string)$key, true);
            $count = count($values);
            $middle = intdiv($count, 2);
            $median = $count % 2 === 1 ? $values[$middle] : intdiv($values[$middle - 1] + $values[$middle], 2);

            $connection->executeStatement(
                'UPDATE tx_analytics_summary_page SET engaged_ms_median = :median
                 WHERE day = :day AND site_identifier = :site AND page_id = :page AND language_uid = :lang
                    AND content_namespace <=> :ns AND content_identifier <=> :ident',
                [
                    'median' => $median, 'day' => $day, 'site' => $siteIdentifier, 'page' => $pageId, 'lang' => $languageUid,
                    'ns' => $namespace, 'ident' => $identifier,
                ]
            );
        }
    }

    private function rebuildVisitorTypeStatsForDay(int $day, string $siteIdentifier, int $dayStart, int $dayEnd): void
    {
        $eventConnection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_event');
        $queryBuilder = $eventConnection->createQueryBuilder();

        $pageVisitorRows = $queryBuilder
            ->selectLiteral('DISTINCT page_id, stable_visitor_hash')
            ->from('tx_analytics_event')
            ->where(
                $queryBuilder->expr()->eq('site_identifier', $queryBuilder->createNamedParameter($siteIdentifier)),
                $queryBuilder->expr()->gte('request_time', $queryBuilder->createNamedParameter($dayStart, Connection::PARAM_INT)),
                $queryBuilder->expr()->lte('request_time', $queryBuilder->createNamedParameter($dayEnd, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('is_bot', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchAllAssociative();

        // Events tracked before the stable_visitor_hash column existed (or any
        // future row where hashing somehow failed) default to '' for this
        // column. Without this guard, all such rows across a page would
        // collapse into one phantom "visitor" with hash '' that gets
        // classified 'new' on its first day and 'returning' on every
        // subsequent day it appears - a fake returning visitor made of
        // unrelated legacy/failed rows. Skip them entirely instead: they must
        // not be counted as a visitor at all.
        $pageVisitorRows = array_values(array_filter(
            $pageVisitorRows,
            static function (array $row): bool {
                return $row['stable_visitor_hash'] !== '';
            }
        ));

        $stableHashes = array_values(array_unique(array_column($pageVisitorRows, 'stable_visitor_hash')));
        $visitorTypeByHash = $this->determineVisitorTypesAndRecordSeen($siteIdentifier, $day, $stableHashes);

        $hitsByPageAndType = [];
        foreach ($pageVisitorRows as $row) {
            $pageId = (int)$row['page_id'];
            $type = $visitorTypeByHash[$row['stable_visitor_hash']];
            $hitsByPageAndType[$pageId][$type] = ($hitsByPageAndType[$pageId][$type] ?? 0) + 1;
        }

        // Unlike every sibling summary table, tx_analytics_visitor_seen (touched
        // a few lines below via determineVisitorTypesAndRecordSeen()) is
        // deliberately NEVER deleted/rebuilt per-day here. It's the one
        // persistent, cumulative table in this aggregation pipeline - that's
        // what makes cross-day returning-visitor detection possible at all.
        $summaryConnection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_visitor_type');
        $summaryConnection->executeStatement(
            'DELETE FROM tx_analytics_summary_visitor_type WHERE day = :day AND site_identifier = :site',
            ['day' => $day, 'site' => $siteIdentifier]
        );

        foreach ($hitsByPageAndType as $pageId => $hitsByType) {
            foreach ($hitsByType as $type => $hits) {
                $summaryConnection->insert('tx_analytics_summary_visitor_type', [
                    'day' => $day,
                    'site_identifier' => $siteIdentifier,
                    'page_id' => $pageId,
                    'visitor_type' => $type,
                    'hits' => $hits,
                ]);
            }
        }
    }

    /**
     * Determines "new" vs "returning" per stable_visitor_hash and records each
     * hash's first/last-seen day in tx_analytics_visitor_seen. Uses LEAST/GREATEST
     * on upsert (not a plain overwrite), so re-running this for the SAME day is
     * always idempotent: first/last_seen_day bookkeeping converges to the same
     * values no matter how many times that one day is re-aggregated.
     *
     * That idempotency guarantee does NOT extend to the order days are
     * aggregated in across a full backfill/re-run: days MUST be processed in
     * ascending chronological order. If day N is classified before its
     * chronological predecessor day N-1 has ever been aggregated, day N's
     * visitor is wrongly classified 'new' (its earlier appearance on day N-1
     * isn't in tx_analytics_visitor_seen yet) - and that wrong classification
     * is written into tx_analytics_summary_visitor_type and never revisited,
     * since nothing currently re-runs a single day in isolation on this basis.
     * Only a later re-run of day N itself would fix it. Callers must therefore
     * preserve ascending order (see getDaysNeedingAggregation()).
     *
     * @param string[] $stableHashes
     * @return array<string,string> stable_visitor_hash => 'new'|'returning'
     */
    private function determineVisitorTypesAndRecordSeen(string $siteIdentifier, int $day, array $stableHashes): array
    {
        if ($stableHashes === []) {
            return [];
        }

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_visitor_seen');
        $queryBuilder = $connection->createQueryBuilder();
        $existingRows = $queryBuilder
            ->select('stable_visitor_hash', 'first_seen_day')
            ->from('tx_analytics_visitor_seen')
            ->where(
                $queryBuilder->expr()->eq('site_identifier', $queryBuilder->createNamedParameter($siteIdentifier)),
                $queryBuilder->expr()->in(
                    'stable_visitor_hash',
                    $queryBuilder->createNamedParameter($stableHashes, Connection::PARAM_STR_ARRAY)
                )
            )
            ->executeQuery()
            ->fetchAllAssociative();

        $firstSeenByHash = [];
        foreach ($existingRows as $row) {
            $firstSeenByHash[$row['stable_visitor_hash']] = (int)$row['first_seen_day'];
        }

        $visitorTypeByHash = [];
        foreach ($stableHashes as $hash) {
            $visitorTypeByHash[$hash] = (isset($firstSeenByHash[$hash]) && $firstSeenByHash[$hash] < $day)
                ? 'returning'
                : 'new';

            $connection->executeStatement(
                'INSERT INTO tx_analytics_visitor_seen (site_identifier, stable_visitor_hash, first_seen_day, last_seen_day)
                 VALUES (:site, :hash, :day1, :day2)
                 ON DUPLICATE KEY UPDATE
                    first_seen_day = LEAST(first_seen_day, :day3),
                    last_seen_day = GREATEST(last_seen_day, :day4)',
                ['site' => $siteIdentifier, 'hash' => $hash, 'day1' => $day, 'day2' => $day, 'day3' => $day, 'day4' => $day]
            );
        }

        return $visitorTypeByHash;
    }

    public function purgeEventsOlderThan(string $siteIdentifier, int $retentionDays): void
    {
        $threshold = (intdiv(time(), 86400) - $retentionDays) * 86400;
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_event');

        $connection->executeStatement(
            'DELETE FROM tx_analytics_event WHERE site_identifier = :site AND request_time < :threshold',
            ['site' => $siteIdentifier, 'threshold' => $threshold]
        );
    }

    public function purgeCustomEventsOlderThan(string $siteIdentifier, int $retentionDays): void
    {
        $threshold = (intdiv(time(), 86400) - $retentionDays) * 86400;
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_custom_event');

        $connection->executeStatement(
            'DELETE FROM tx_analytics_custom_event WHERE site_identifier = :site AND created < :threshold',
            ['site' => $siteIdentifier, 'threshold' => $threshold]
        );
    }

    public function purgeVisitorSeenOlderThan(string $siteIdentifier, int $retentionDays): void
    {
        $threshold = (intdiv(time(), 86400) - $retentionDays) * 86400;
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_visitor_seen');

        $connection->executeStatement(
            'DELETE FROM tx_analytics_visitor_seen WHERE site_identifier = :site AND last_seen_day < :threshold',
            ['site' => $siteIdentifier, 'threshold' => $threshold]
        );
    }
}
