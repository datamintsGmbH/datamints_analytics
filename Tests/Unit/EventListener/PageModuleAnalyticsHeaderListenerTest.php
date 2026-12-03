<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\EventListener;

use Datamints\Analytics\Domain\Repository\PageRepository;
use Datamints\Analytics\EventListener\PageModuleAnalyticsHeaderListener;
use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\Service\AccessibleSiteResolver;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

class PageModuleAnalyticsHeaderListenerTest extends TestCase
{
    private function buildSubject(
        ?Site $site,
        array $accessibleSiteIdentifiers,
        int $doktype
    ): PageModuleAnalyticsHeaderListener {
        $siteFinder = $this->createMock(SiteFinder::class);
        if ($site === null) {
            $siteFinder->method('getSiteByPageId')->willThrowException(new \RuntimeException('no site'));
        } else {
            $siteFinder->method('getSiteByPageId')->willReturn($site);
        }

        $accessibleSiteResolver = $this->createMock(AccessibleSiteResolver::class);
        $accessibleSiteResolver->method('getAccessibleSiteIdentifiers')->willReturn($accessibleSiteIdentifiers);

        $pageRepository = $this->createMock(PageRepository::class);
        $pageRepository->method('getDoktype')->willReturn($doktype);

        $summaryRepository = $this->createMock(SummaryRepository::class);
        $summaryRepository->method('getDailyPageviewsSeriesForPage')->willReturn(['2026-09-20' => 3]);

        $pageRenderer = $this->createMock(PageRenderer::class);
        $uriBuilder = $this->createMock(UriBuilder::class);
        $backendViewFactory = $this->createMock(BackendViewFactory::class);

        return new PageModuleAnalyticsHeaderListener(
            $siteFinder,
            $accessibleSiteResolver,
            $pageRepository,
            $summaryRepository,
            $pageRenderer,
            $uriBuilder,
            $backendViewFactory
        );
    }

    /**
     * @test
     */
    public function rendersNothingWhenNoPageIsSelected(): void
    {
        $subject = $this->buildSubject(null, [], 0);

        self::assertSame('', $subject->render(0, new ServerRequest()));
    }

    /**
     * @test
     */
    public function rendersNothingWhenPageHasNoSite(): void
    {
        $subject = $this->buildSubject(null, [], 0);

        self::assertSame('', $subject->render(8, new ServerRequest()));
    }

    /**
     * @test
     */
    public function rendersNothingWhenAnalyticsIsDisabledForTheSite(): void
    {
        $site = new Site('main', 1, ['base' => '/', 'analytics' => ['enabled' => false]]);
        $subject = $this->buildSubject($site, ['main'], 1);

        self::assertSame('', $subject->render(8, new ServerRequest()));
    }

    /**
     * @test
     */
    public function rendersNothingWhenSiteIsNotAccessibleToTheBackendUser(): void
    {
        $site = new Site('main', 1, ['base' => '/', 'analytics' => ['enabled' => true]]);
        $subject = $this->buildSubject($site, ['other-site'], 1);

        self::assertSame('', $subject->render(8, new ServerRequest()));
    }

    /**
     * @test
     */
    public function rendersNothingForExcludedDoktype(): void
    {
        $site = new Site('main', 1, ['base' => '/', 'analytics' => ['enabled' => true]]);
        $subject = $this->buildSubject($site, ['main'], 4);

        self::assertSame('', $subject->render(8, new ServerRequest()));
    }
}
