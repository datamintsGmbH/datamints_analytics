<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\ExportApi;

use Datamints\Analytics\ExportApi\ExportDataBuilder;
use Datamints\Analytics\Service\AggregationState;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class ExportDataBuilderTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['dashboard', 'scheduler'];

    protected array $testExtensionsToLoad = [
        'typo3conf/ext/news',
        'typo3conf/ext/datamints_analytics',
    ];

    private const DAY0 = 1_780_000_000 - (1_780_000_000 % 86400);

    private function day(int $n): int
    {
        return self::DAY0 + $n * 86400;
    }

    private function date(int $n): \DateTimeImmutable
    {
        return new \DateTimeImmutable(gmdate('Y-m-d', $this->day($n)), new \DateTimeZone('UTC'));
    }

    private function site(string $identifier = 'main', string $base = 'https://www.example.com/'): Site
    {
        $configPath = Environment::getConfigPath() . '/sites/' . $identifier;
        GeneralUtility::mkdir_deep($configPath);
        file_put_contents($configPath . '/config.yaml', Yaml::dump([
            'rootPageId' => 1,
            'base' => $base,
            'languages' => [[
                'languageId' => 0, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF-8', 'base' => '/', 'enabled' => true,
            ]],
        ]));

        return GeneralUtility::makeInstance(SiteFinder::class)->getSiteByIdentifier($identifier);
    }

    private function insert(string $table, array $data): void
    {
        GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable($table)->insert($table, $data);
    }

    private function pages(): void
    {
        $this->insert('pages', ['uid' => 1, 'pid' => 0, 'title' => 'Start', 'slug' => '/', 'is_siteroot' => 1]);
        $this->insert('pages', ['uid' => 12, 'pid' => 1, 'title' => 'Kontakt', 'slug' => '/kontakt']);
        $this->insert('pages', ['uid' => 13, 'pid' => 1, 'title' => 'Weg', 'slug' => '/weg', 'deleted' => 1]);
    }

    private function aggregated(int $firstDay, int $lastDay, string $site = 'main'): void
    {
        $this->insert('tx_analytics_summary_site', ['day' => $this->day($firstDay), 'site_identifier' => $site, 'pageviews' => 1, 'unique_visitors' => 1]);
        GeneralUtility::makeInstance(Registry::class)->set('datamints_analytics', AggregationState::registryKey($site), $this->day($lastDay) + 86400);
    }

    private function subject(): ExportDataBuilder
    {
        return $this->get(ExportDataBuilder::class);
    }

    #[Test]
    public function buildsDaysInRange(): void
    {
        $this->pages();
        $this->insert('tx_analytics_summary_site', ['day' => $this->day(0), 'site_identifier' => 'main', 'pageviews' => 120, 'unique_visitors' => 80]);
        $this->insert('tx_analytics_summary_site', ['day' => $this->day(1), 'site_identifier' => 'main', 'pageviews' => 7, 'unique_visitors' => 5]);
        GeneralUtility::makeInstance(Registry::class)->set('datamints_analytics', AggregationState::registryKey('main'), $this->day(1) + 86400);
        $this->insert('tx_analytics_summary_page', ['day' => $this->day(0), 'site_identifier' => 'main', 'page_id' => 12, 'language_uid' => 0, 'url_path' => '/kontakt', 'pageviews' => 10, 'unique_visitors' => 9]);
        $this->insert('tx_analytics_summary_page', ['day' => $this->day(0), 'site_identifier' => 'main', 'page_id' => 1, 'language_uid' => 0, 'url_path' => '/', 'pageviews' => 30, 'unique_visitors' => 20]);
        $this->insert('tx_analytics_summary_bounce', ['day' => $this->day(0), 'site_identifier' => 'main', 'page_id' => 12, 'sessions' => 4, 'bounces' => 2]);
        $this->insert('tx_analytics_summary_bounce', ['day' => $this->day(0), 'site_identifier' => 'main', 'page_id' => 1, 'sessions' => 6, 'bounces' => 1]);
        foreach ([['direct', 40], ['search', 30], ['social', 2], ['external', 5], ['ai', 1], ['internal', 99]] as [$type, $hits]) {
            $this->insert('tx_analytics_summary_referrer', ['day' => $this->day(0), 'site_identifier' => 'main', 'page_id' => 12, 'referrer_type' => $type, 'hits' => $hits]);
        }

        $result = $this->subject()->build($this->site(), $this->date(0), $this->date(1));

        self::assertSame(1, $result['api_version']);
        self::assertSame('main', $result['site']);
        self::assertSame('https://www.example.com/', $result['base']);
        self::assertSame(gmdate('Y-m-d', $this->day(0)), $result['data_since']);
        self::assertSame(gmdate('Y-m-d', $this->day(1)), $result['aggregated_until']);
        self::assertSame(30, $result['retention_days']);
        self::assertCount(2, $result['days']);

        $first = $result['days'][0];
        self::assertSame(gmdate('Y-m-d', $this->day(0)), $first['day']);
        self::assertSame(['pageviews' => 120, 'unique_visitors' => 80, 'entries' => 10, 'bounces' => 3], $first['site']);
        self::assertSame(['direct' => 40, 'search' => 30, 'social' => 2, 'external' => 5, 'ai' => 1], $first['channels']);
        self::assertSame(
            [
                ['url' => 'https://www.example.com/', 'page_id' => 1, 'language' => 0, 'content' => null, 'title' => 'Start', 'pageviews' => 30, 'unique_visitors' => 20],
                ['url' => 'https://www.example.com/kontakt', 'page_id' => 12, 'language' => 0, 'content' => null, 'title' => 'Kontakt', 'pageviews' => 10, 'unique_visitors' => 9],
            ],
            $first['pages']
        );
        self::assertSame(6, $first['entry_pages'][0]['entries']);

        $second = $result['days'][1];
        self::assertSame(['pageviews' => 7, 'unique_visitors' => 5, 'entries' => 0, 'bounces' => 0], $second['site']);
        self::assertSame([], $second['pages']);
        self::assertSame([], $second['entry_pages']);
        self::assertSame(['direct' => 0, 'search' => 0, 'social' => 0, 'external' => 0, 'ai' => 0], $second['channels']);
    }

    #[Test]
    public function clipsToDataSinceAndAggregatedUntil(): void
    {
        $this->insert('tx_analytics_summary_site', ['day' => $this->day(3), 'site_identifier' => 'main', 'pageviews' => 1]);
        $this->insert('tx_analytics_summary_site', ['day' => $this->day(4), 'site_identifier' => 'main', 'pageviews' => 1]);
        $this->insert('tx_analytics_summary_site', ['day' => $this->day(6), 'site_identifier' => 'main', 'pageviews' => 1]);
        $this->insert('tx_analytics_summary_site', ['day' => $this->day(7), 'site_identifier' => 'main', 'pageviews' => 1]);
        $this->insert('tx_analytics_summary_site', ['day' => $this->day(8), 'site_identifier' => 'main', 'pageviews' => 1]);
        GeneralUtility::makeInstance(Registry::class)->set('datamints_analytics', AggregationState::registryKey('main'), $this->day(7) + 86400);

        $result = $this->subject()->build($this->site(), $this->date(0), $this->date(9));

        self::assertSame(
            array_map(fn(int $n): string => gmdate('Y-m-d', $this->day($n)), [3, 4, 5, 6, 7]),
            array_column($result['days'], 'day')
        );
        self::assertSame(0, $result['days'][2]['site']['pageviews']);
    }

    #[Test]
    public function noDataYet(): void
    {
        $result = $this->subject()->build($this->site(), $this->date(0), $this->date(5));

        self::assertNull($result['data_since']);
        self::assertSame([], $result['days']);
    }

    #[Test]
    public function urlFromStoredPathOrRouter(): void
    {
        $this->pages();
        $this->aggregated(0, 0);
        $row = ['day' => $this->day(0), 'site_identifier' => 'main', 'language_uid' => 0, 'pageviews' => 1];
        $this->insert('tx_analytics_summary_page', array_merge($row, ['page_id' => 12, 'url_path' => '/stored']));
        $this->insert('tx_analytics_summary_page', array_merge($row, ['page_id' => 1, 'pageviews' => 2]));
        $this->insert('tx_analytics_summary_page', array_merge($row, ['page_id' => 12, 'content_namespace' => 'tx_news_pi1', 'content_identifier' => 'news:42', 'pageviews' => 3]));
        $this->insert('tx_analytics_summary_page', array_merge($row, ['page_id' => 13, 'pageviews' => 4]));

        $pages = $this->subject()->build($this->site(), $this->date(0), $this->date(0))['days'][0]['pages'];
        $byViews = array_column($pages, 'url', 'pageviews');

        self::assertNull($byViews[4]);
        self::assertNull($byViews[3]);
        self::assertSame('https://www.example.com/', $byViews[2]);
        self::assertSame('https://www.example.com/stored', $byViews[1]);
        self::assertNull($pages[0]['title']);
    }

    #[Test]
    public function entryPagesUseDefaultLanguageUrl(): void
    {
        $this->pages();
        $this->aggregated(0, 0);
        $this->insert('tx_analytics_summary_bounce', ['day' => $this->day(0), 'site_identifier' => 'main', 'page_id' => 12, 'sessions' => 4, 'bounces' => 2]);

        $entry = $this->subject()->build($this->site(), $this->date(0), $this->date(0))['days'][0]['entry_pages'][0];

        self::assertSame(['page_id' => 12, 'url' => 'https://www.example.com/kontakt', 'entries' => 4, 'bounces' => 2], $entry);
    }

    #[Test]
    public function contentTitle(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tx_news_domain_model_news.csv');
        $this->pages();
        $this->aggregated(0, 0);
        $this->insert('tx_analytics_summary_page', [
            'day' => $this->day(0), 'site_identifier' => 'main', 'page_id' => 12, 'language_uid' => 0,
            'content_namespace' => 'tx_news_pi1', 'content_identifier' => 'news:42', 'pageviews' => 3,
        ]);

        $page = $this->subject()->build($this->site(), $this->date(0), $this->date(0))['days'][0]['pages'][0];

        self::assertSame(['namespace' => 'tx_news_pi1', 'identifier' => 'news:42'], $page['content']);
        self::assertStringContainsString('Beispiel-Veranstaltung 2026', (string)$page['title']);
    }

    #[Test]
    public function sitesAreSeparated(): void
    {
        $this->pages();
        $this->aggregated(0, 0);
        $this->insert('tx_analytics_summary_site', ['day' => $this->day(0), 'site_identifier' => 'other', 'pageviews' => 500]);
        $this->insert('tx_analytics_summary_page', ['day' => $this->day(0), 'site_identifier' => 'other', 'page_id' => 12, 'url_path' => '/x', 'pageviews' => 500]);
        $this->insert('tx_analytics_summary_bounce', ['day' => $this->day(0), 'site_identifier' => 'other', 'page_id' => 12, 'sessions' => 9]);
        $this->insert('tx_analytics_summary_referrer', ['day' => $this->day(0), 'site_identifier' => 'other', 'page_id' => 12, 'referrer_type' => 'ai', 'hits' => 9]);

        $day = $this->subject()->build($this->site(), $this->date(0), $this->date(0))['days'][0];

        self::assertSame(1, $day['site']['pageviews']);
        self::assertSame([], $day['pages']);
        self::assertSame([], $day['entry_pages']);
        self::assertSame(0, $day['channels']['ai']);
    }

    #[Test]
    public function hostLessSiteBaseUsesRequestOriginForAllUrls(): void
    {
        $this->pages();
        $this->aggregated(0, 0);
        $row = ['day' => $this->day(0), 'site_identifier' => 'main', 'language_uid' => 0, 'pageviews' => 1];
        $this->insert('tx_analytics_summary_page', array_merge($row, ['page_id' => 12, 'url_path' => '/stored']));
        $this->insert('tx_analytics_summary_page', array_merge($row, ['page_id' => 12, 'pageviews' => 2]));
        $this->insert('tx_analytics_summary_bounce', ['day' => $this->day(0), 'site_identifier' => 'main', 'page_id' => 12, 'sessions' => 4, 'bounces' => 2]);

        $result = $this->subject()->build($this->site('main', '/'), $this->date(0), $this->date(0), 'https://www.example.com');
        $day = $result['days'][0];

        self::assertSame('https://www.example.com/', $result['base']);
        self::assertSame(['https://www.example.com/kontakt', 'https://www.example.com/stored'], array_column($day['pages'], 'url'));
        self::assertSame('https://www.example.com/kontakt', $day['entry_pages'][0]['url']);
    }

    #[Test]
    public function labelIsResolvedOncePerRecordWithinOneBuild(): void
    {
        $this->pages();
        $this->aggregated(0, 2);
        for ($n = 0; $n <= 2; $n++) {
            $this->insert('tx_analytics_summary_page', [
                'day' => $this->day($n), 'site_identifier' => 'main', 'page_id' => 12, 'language_uid' => 0,
                'content_namespace' => 'counting', 'content_identifier' => 'x:1', 'pageviews' => 1,
            ]);
        }
        $resolver = new class implements \Datamints\Analytics\ContentContext\ContentContextResolverInterface {
            public int $calls = 0;
            public function supports(string $pluginNamespace): bool
            {
                return $pluginNamespace === 'counting';
            }
            public function resolveLabel(string $pluginNamespace, string $identifier): ?string
            {
                $this->calls++;
                return 'Label';
            }
        };
        $subject = new ExportDataBuilder(
            $this->get(ConnectionPool::class),
            $this->get(\Datamints\Analytics\Domain\Repository\SummaryRepository::class),
            $this->get(AggregationState::class),
            new \Datamints\Analytics\ContentContext\ContentContextResolverRegistry([$resolver]),
        );

        $result = $subject->build($this->site(), $this->date(0), $this->date(2));

        self::assertSame(['Label', 'Label', 'Label'], array_map(static fn(array $d): ?string => $d['pages'][0]['title'], $result['days']));
        self::assertSame(1, $resolver->calls);
    }

    #[Test]
    public function nonDefaultLanguagePageUsesTranslatedTitleWithFallback(): void
    {
        $this->pages();
        $this->insert('pages', ['uid' => 120, 'pid' => 1, 'title' => 'Kontakt EN', 'slug' => '/contact', 'sys_language_uid' => 1, 'l10n_parent' => 12]);
        $this->insert('pages', ['uid' => 121, 'pid' => 1, 'title' => 'Kontakt FR deleted', 'slug' => '/contact-fr', 'sys_language_uid' => 2, 'l10n_parent' => 12, 'deleted' => 1]);
        $this->aggregated(0, 0);
        $row = ['day' => $this->day(0), 'site_identifier' => 'main', 'page_id' => 12, 'url_path' => '/x', 'pageviews' => 1];
        foreach ([0, 1, 2, 3] as $language) {
            $this->insert('tx_analytics_summary_page', array_merge($row, ['language_uid' => $language, 'url_path' => '/x' . $language, 'pageviews' => 10 - $language]));
        }

        $pages = $this->subject()->build($this->site(), $this->date(0), $this->date(0))['days'][0]['pages'];
        $titles = array_column($pages, 'title', 'language');

        self::assertSame('Kontakt', $titles[0]);
        self::assertSame('Kontakt EN', $titles[1]);
        self::assertSame('Kontakt', $titles[2], 'deleted translation falls back to default title');
        self::assertSame('Kontakt', $titles[3], 'missing translation falls back to default title');
    }
}
