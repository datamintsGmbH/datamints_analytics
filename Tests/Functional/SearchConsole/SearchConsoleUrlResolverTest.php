<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\SearchConsole;

use Datamints\Analytics\SearchConsole\SearchConsoleUrlResolver;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class SearchConsoleUrlResolverTest extends FunctionalTestCase
{
    protected $testExtensionsToLoad = [
        'typo3conf/ext/datamints_analytics',
    ];

    private const SITE_IDENTIFIER = 'hut';
    private const ROOT_PAGE_ID = 1;
    private const UEBER_UNS_PAGE_ID = 2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->writeSiteConfiguration(self::SITE_IDENTIFIER, [
            'rootPageId' => self::ROOT_PAGE_ID,
            'base' => 'https://www.hut-weilheim.de/',
        ]);

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $connection->insert('pages', [
            'uid' => self::ROOT_PAGE_ID,
            'pid' => 0,
            'doktype' => 1,
            'is_siteroot' => 1,
            'title' => 'Root',
            'slug' => '/',
        ]);
        $connection->insert('pages', [
            'uid' => self::UEBER_UNS_PAGE_ID,
            'pid' => self::ROOT_PAGE_ID,
            'doktype' => 1,
            'title' => 'Ueber uns',
            'slug' => '/ueber-uns',
        ]);
    }

    private function writeSiteConfiguration(string $identifier, array $configuration): void
    {
        $configPath = Environment::getConfigPath() . '/sites/' . $identifier;
        GeneralUtility::mkdir_deep($configPath);
        file_put_contents($configPath . '/config.yaml', Yaml::dump($configuration));
    }

    /**
     * Fetches a fresh SiteFinder rather than the DI container's shared
     * instance - the container's SiteFinder is constructed once at kernel
     * boot (before this test's setUp() writes config.yaml) and never
     * re-reads the filesystem afterwards.
     */
    private function getSite(): \TYPO3\CMS\Core\Site\Entity\SiteInterface
    {
        return GeneralUtility::makeInstance(SiteFinder::class)->getSiteByIdentifier(self::SITE_IDENTIFIER);
    }

    /**
     * @test
     */
    public function resolveReturnsPageIdForAKnownUrl(): void
    {
        $site = $this->getSite();
        $resolver = $this->get(SearchConsoleUrlResolver::class);

        $result = $resolver->resolve($site, 'https://www.hut-weilheim.de/ueber-uns');

        self::assertSame(self::UEBER_UNS_PAGE_ID, $result['pageId']);
        self::assertNull($result['contentNamespace']);
        self::assertNull($result['contentIdentifier']);
    }

    /**
     * @test
     */
    public function resolveNormalizesSchemeAndWwwBeforeMatching(): void
    {
        $site = $this->getSite();
        $resolver = $this->get(SearchConsoleUrlResolver::class);

        // GSC Domain properties mix http/https and www/non-www into one
        // result set - this URL matches neither the scheme nor the host
        // exactly as configured on the site, and must still resolve.
        $result = $resolver->resolve($site, 'http://hut-weilheim.de/ueber-uns');

        self::assertSame(self::UEBER_UNS_PAGE_ID, $result['pageId']);
    }

    /**
     * @test
     */
    public function resolveReturnsZeroPageIdForAnUnroutableUrl(): void
    {
        $site = $this->getSite();
        $resolver = $this->get(SearchConsoleUrlResolver::class);

        $result = $resolver->resolve($site, 'https://www.hut-weilheim.de/this-page-was-deleted');

        self::assertSame(0, $result['pageId']);
        self::assertNull($result['contentNamespace']);
        self::assertNull($result['contentIdentifier']);
    }
}
