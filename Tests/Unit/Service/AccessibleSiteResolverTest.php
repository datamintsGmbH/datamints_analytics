<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\Service;

use Datamints\Analytics\Service\AccessibleSiteResolver;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

class AccessibleSiteResolverTest extends TestCase
{
    /**
     * @var mixed
     */
    private $originalBeUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalBeUser = $GLOBALS['BE_USER'] ?? null;
    }

    protected function tearDown(): void
    {
        $GLOBALS['BE_USER'] = $this->originalBeUser;
        parent::tearDown();
    }

    /**
     * @test
     */
    public function adminUserGetsAllSitesAndTheirRootPageIds(): void
    {
        $siteA = new Site('site-a', 1, ['base' => 'https://a.example.com/']);
        $siteB = new Site('site-b', 2, ['base' => 'https://b.example.com/']);

        $siteFinder = $this->createMock(SiteFinder::class);
        $siteFinder->method('getAllSites')->willReturn([$siteA, $siteB]);

        $beUser = $this->createMock(BackendUserAuthentication::class);
        $beUser->method('isAdmin')->willReturn(true);
        $GLOBALS['BE_USER'] = $beUser;

        $subject = new AccessibleSiteResolver($siteFinder);

        self::assertSame(['site-a', 'site-b'], $subject->getAccessibleSiteIdentifiers());
        self::assertSame([1, 2], $subject->getAccessibleSiteRootPageIds());
    }

    /**
     * @test
     */
    public function nonAdminUserOnlyGetsSitesInsideTheirWebMount(): void
    {
        $siteA = new Site('site-a', 1, ['base' => 'https://a.example.com/']);
        $siteB = new Site('site-b', 2, ['base' => 'https://b.example.com/']);

        $siteFinder = $this->createMock(SiteFinder::class);
        $siteFinder->method('getAllSites')->willReturn([$siteA, $siteB]);

        $beUser = $this->createMock(BackendUserAuthentication::class);
        $beUser->method('isAdmin')->willReturn(false);
        $beUser->method('isInWebMount')->willReturnMap([
            [1, '', null, null],
            [2, '', null, 2],
        ]);
        $GLOBALS['BE_USER'] = $beUser;

        $subject = new AccessibleSiteResolver($siteFinder);

        self::assertSame(['site-b'], array_values($subject->getAccessibleSiteIdentifiers()));
        self::assertSame([2], array_values($subject->getAccessibleSiteRootPageIds()));
    }

    /**
     * @test
     */
    public function withoutBackendUserAllSitesAreConsideredAccessible(): void
    {
        $siteA = new Site('site-a', 1, ['base' => 'https://a.example.com/']);

        $siteFinder = $this->createMock(SiteFinder::class);
        $siteFinder->method('getAllSites')->willReturn([$siteA]);

        $GLOBALS['BE_USER'] = null;

        $subject = new AccessibleSiteResolver($siteFinder);

        self::assertSame(['site-a'], $subject->getAccessibleSiteIdentifiers());
        self::assertSame([1], $subject->getAccessibleSiteRootPageIds());
    }
}
