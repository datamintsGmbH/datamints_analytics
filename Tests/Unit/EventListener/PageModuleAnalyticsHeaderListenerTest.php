<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\EventListener;

use Datamints\Analytics\Domain\Repository\ChangeHistoryRepository;
use Datamints\Analytics\Domain\Repository\PageRepository;
use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\EventListener\PageModuleAnalyticsHeaderListener;
use Datamints\Analytics\Service\AccessibleSiteResolver;
use Datamints\Analytics\Service\PageHeaderDataBuilder;
use Datamints\Analytics\Service\TrendBuilder;
use PHPUnit\Framework\Attributes\Test;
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
        $siteFinder = $this->createStub(SiteFinder::class);
        if ($site === null) {
            $siteFinder->method('getSiteByPageId')->willThrowException(new \RuntimeException('no site'));
        } else {
            $siteFinder->method('getSiteByPageId')->willReturn($site);
        }

        $accessibleSiteResolver = $this->createStub(AccessibleSiteResolver::class);
        $accessibleSiteResolver->method('getAccessibleSiteIdentifiers')->willReturn($accessibleSiteIdentifiers);

        $pageRepository = $this->createStub(PageRepository::class);
        $pageRepository->method('getDoktype')->willReturn($doktype);

        // render() returns early in all these cases, so the data builder is never asked for data.
        $pageHeaderDataBuilder = new PageHeaderDataBuilder(
            $this->createStub(SummaryRepository::class),
            $this->createStub(ChangeHistoryRepository::class),
            new TrendBuilder()
        );

        $pageRenderer = $this->createStub(PageRenderer::class);
        $uriBuilder = $this->createStub(UriBuilder::class);
        // BackendViewFactory is final and cannot be doubled; render() returns early in all these cases, so it is never used.
        $backendViewFactory = (new \ReflectionClass(BackendViewFactory::class))->newInstanceWithoutConstructor();

        return new PageModuleAnalyticsHeaderListener(
            $siteFinder,
            $accessibleSiteResolver,
            $pageRepository,
            $pageHeaderDataBuilder,
            $pageRenderer,
            $uriBuilder,
            $backendViewFactory
        );
    }

    #[Test]
    public function rendersNothingWhenNoPageIsSelected(): void
    {
        $subject = $this->buildSubject(null, [], 0);

        self::assertSame('', $subject->render(0, new ServerRequest()));
    }

    #[Test]
    public function rendersNothingWhenPageHasNoSite(): void
    {
        $subject = $this->buildSubject(null, [], 0);

        self::assertSame('', $subject->render(8, new ServerRequest()));
    }

    #[Test]
    public function rendersNothingWhenAnalyticsIsDisabledForTheSite(): void
    {
        $site = new Site('main', 1, ['base' => '/', 'analytics' => ['enabled' => false]]);
        $subject = $this->buildSubject($site, ['main'], 1);

        self::assertSame('', $subject->render(8, new ServerRequest()));
    }

    #[Test]
    public function rendersNothingWhenSiteIsNotAccessibleToTheBackendUser(): void
    {
        $site = new Site('main', 1, ['base' => '/', 'analytics' => ['enabled' => true]]);
        $subject = $this->buildSubject($site, ['other-site'], 1);

        self::assertSame('', $subject->render(8, new ServerRequest()));
    }

    #[Test]
    public function rendersNothingForExcludedDoktype(): void
    {
        $site = new Site('main', 1, ['base' => '/', 'analytics' => ['enabled' => true]]);
        $subject = $this->buildSubject($site, ['main'], 4);

        self::assertSame('', $subject->render(8, new ServerRequest()));
    }
}
