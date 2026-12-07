<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\SearchConsole;

use Datamints\Analytics\ContentContext\ContentContextResolverRegistry;
use Datamints\Analytics\SearchConsole\SearchConsoleUrlResolver;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Configuration\Features;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Routing\RequestContextFactory;
use TYPO3\CMS\Core\Routing\SiteMatcher;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class SearchConsoleUrlResolverTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'dashboard',
        'scheduler',
    ];

    protected array $testExtensionsToLoad = [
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
    private function getSite(string $identifier = self::SITE_IDENTIFIER): \TYPO3\CMS\Core\Site\Entity\SiteInterface
    {
        return GeneralUtility::makeInstance(SiteFinder::class)->getSiteByIdentifier($identifier);
    }

    /**
     * Built with a fresh SiteMatcher/SiteFinder rather than the DI
     * container's shared instance, for the same reason as getSite(): the
     * container's SiteMatcher is constructed lazily on first use and then
     * cached for the rest of this test class's run, so a test that writes
     * an additional site configuration (see the cross-site test below)
     * cannot rely on it being picked up if an earlier test method already
     * triggered construction with a smaller set of sites on disk.
     */
    private function buildResolver(): SearchConsoleUrlResolver
    {
        return new SearchConsoleUrlResolver(
            new SiteMatcher(
                GeneralUtility::makeInstance(Features::class),
                GeneralUtility::makeInstance(SiteFinder::class),
                GeneralUtility::makeInstance(RequestContextFactory::class)
            ),
            $this->get(ContentContextResolverRegistry::class)
        );
    }

    #[Test]
    public function resolveReturnsPageIdForAKnownUrl(): void
    {
        $site = $this->getSite();
        $resolver = $this->buildResolver();

        $result = $resolver->resolve($site, 'https://www.hut-weilheim.de/ueber-uns');

        self::assertSame(self::UEBER_UNS_PAGE_ID, $result['pageId']);
        self::assertNull($result['contentNamespace']);
        self::assertNull($result['contentIdentifier']);
    }

    #[Test]
    public function resolveNormalizesSchemeAndWwwBeforeMatching(): void
    {
        $site = $this->getSite();
        $resolver = $this->buildResolver();

        // GSC Domain properties mix http/https and www/non-www into one
        // result set - this URL matches neither the scheme nor the host
        // exactly as configured on the site, and must still resolve.
        $result = $resolver->resolve($site, 'http://hut-weilheim.de/ueber-uns');

        self::assertSame(self::UEBER_UNS_PAGE_ID, $result['pageId']);
    }

    #[Test]
    public function resolveReturnsZeroPageIdForAnUnroutableUrl(): void
    {
        $site = $this->getSite();
        $resolver = $this->buildResolver();

        $result = $resolver->resolve($site, 'https://www.hut-weilheim.de/this-page-was-deleted');

        self::assertSame(0, $result['pageId']);
        self::assertNull($result['contentNamespace']);
        self::assertNull($result['contentIdentifier']);
    }

    #[Test]
    public function resolveReturnsZeroPageIdWhenTheUrlActuallyBelongsToADifferentSite(): void
    {
        // A second site on the SAME host, differentiated only by a base
        // path prefix - a perfectly normal multi-site TYPO3 setup.
        // SiteMatcher resolves across ALL configured sites, independently
        // of which $site the caller passed in.
        $this->writeSiteConfiguration('other-site', [
            'rootPageId' => 100,
            'base' => 'https://www.hut-weilheim.de/other/',
        ]);
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $connection->insert('pages', [
            'uid' => 100,
            'pid' => 0,
            'doktype' => 1,
            'is_siteroot' => 1,
            'title' => 'Other Site Root',
            'slug' => '/',
        ]);

        $site = $this->getSite();
        $resolver = $this->buildResolver();

        // This URL is physically under "other-site"'s base path, so
        // SiteMatcher resolves it there with tail "ueber-uns" - which
        // coincidentally collides with a real slug in $site's (hut's) OWN
        // tree (self::UEBER_UNS_PAGE_ID). Without cross-checking which site
        // SiteMatcher actually resolved, PageRouter would be asked to match
        // that tail against $site's page tree and wrongly return page 2 -
        // a real but unrelated page, not a sign that resolution failed.
        $result = $resolver->resolve($site, 'https://www.hut-weilheim.de/other/ueber-uns');

        self::assertSame(0, $result['pageId']);
        self::assertNull($result['contentNamespace']);
        self::assertNull($result['contentIdentifier']);
    }
}
