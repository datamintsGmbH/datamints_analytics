<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\Dashboard;

use Datamints\Analytics\Dashboard\SearchConsoleOpportunitiesDataProvider;
use Datamints\Analytics\Domain\Repository\PageRepository;
use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\Service\AccessibleSiteResolver;
use Datamints\Analytics\Service\SiteLabelResolver;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class SearchConsoleOpportunitiesDataProviderTest extends TestCase
{
    #[Test]
    public function getOpportunitiesFiltersHighImpressionsLowCtrMidPosition(): void
    {
        $siteResolver = $this->createStub(AccessibleSiteResolver::class);
        $siteResolver->method('getAccessibleSiteIdentifiers')->willReturn(['main']);

        $summaryRepository = $this->createStub(SummaryRepository::class);
        $summaryRepository->method('getSearchConsolePageStatsSiteWide')->willReturn([
            ['page_id' => 1, 'impressions' => 500, 'clicks' => 2, 'ctr' => 0.004, 'position' => 8.0], // qualifies: position 5-15, low CTR, high impressions
            ['page_id' => 2, 'impressions' => 500, 'clicks' => 100, 'ctr' => 0.2, 'position' => 8.0],  // high CTR, excluded
        ]);

        $pageRepository = $this->createStub(PageRepository::class);
        $pageRepository->method('getTitleAndSlug')->willReturn(['title' => 'Startseite', 'slug' => '/']);

        $provider = new SearchConsoleOpportunitiesDataProvider($summaryRepository, $siteResolver, $pageRepository);
        $opportunities = $provider->getOpportunities();

        self::assertCount(1, $opportunities);
        self::assertSame(1, $opportunities[0]['pageId']);
    }

    #[Test]
    public function getOpportunitiesExcludesLowImpressionsAndOutOfRangePosition(): void
    {
        $siteResolver = $this->createStub(AccessibleSiteResolver::class);
        $siteResolver->method('getAccessibleSiteIdentifiers')->willReturn(['main']);

        $summaryRepository = $this->createStub(SummaryRepository::class);
        $summaryRepository->method('getSearchConsolePageStatsSiteWide')->willReturn([
            // too few impressions despite otherwise qualifying ctr/position
            ['page_id' => 3, 'impressions' => 50, 'clicks' => 1, 'ctr' => 0.02, 'position' => 10.0],
            // position too good (rank 1 - already winning, not an "opportunity")
            ['page_id' => 4, 'impressions' => 500, 'clicks' => 5, 'ctr' => 0.01, 'position' => 1.0],
            // position too far down to realistically improve
            ['page_id' => 5, 'impressions' => 500, 'clicks' => 5, 'ctr' => 0.01, 'position' => 40.0],
        ]);

        $pageRepository = $this->createStub(PageRepository::class);
        $pageRepository->method('getTitleAndSlug')->willReturn(['title' => 'Seite', 'slug' => '/seite']);

        $provider = new SearchConsoleOpportunitiesDataProvider($summaryRepository, $siteResolver, $pageRepository);

        self::assertSame([], $provider->getOpportunities());
    }

    #[Test]
    public function getOpportunitiesResolvesTitleAndSlugPerPage(): void
    {
        $siteResolver = $this->createStub(AccessibleSiteResolver::class);
        $siteResolver->method('getAccessibleSiteIdentifiers')->willReturn(['main']);

        $summaryRepository = $this->createStub(SummaryRepository::class);
        $summaryRepository->method('getSearchConsolePageStatsSiteWide')->willReturn([
            ['page_id' => 7, 'impressions' => 200, 'clicks' => 1, 'ctr' => 0.005, 'position' => 9.0],
        ]);

        $pageRepository = $this->createMock(PageRepository::class);
        $pageRepository->expects(self::once())->method('getTitleAndSlug')
            ->with(7)
            ->willReturn(['title' => 'Vereinsabende', 'slug' => '/vereinsabende']);

        $provider = new SearchConsoleOpportunitiesDataProvider($summaryRepository, $siteResolver, $pageRepository);
        $opportunities = $provider->getOpportunities();

        self::assertSame('Vereinsabende', $opportunities[0]['title']);
        self::assertSame('/vereinsabende', $opportunities[0]['slug']);
    }

    #[Test]
    public function getOpportunitiesLabelsPagesWithTheirSite(): void
    {
        $siteResolver = $this->createStub(AccessibleSiteResolver::class);
        $siteResolver->method('getAccessibleSiteIdentifiers')->willReturn(['main', 'pro']);
        $summaryRepository = $this->createStub(SummaryRepository::class);
        $summaryRepository->method('getSearchConsolePageStatsSiteWide')->willReturn([
            ['page_id' => 1, 'impressions' => 500, 'clicks' => 2, 'ctr' => 0.004, 'position' => 8.0],
        ]);
        $pageRepository = $this->createStub(PageRepository::class);
        $pageRepository->method('getTitleAndSlug')->willReturn(['title' => 'Kontakt', 'slug' => '/kontakt']);
        $siteLabelResolver = $this->createMock(SiteLabelResolver::class);
        $siteLabelResolver->expects(self::once())->method('labelPagesIfMixed')
            ->with(self::anything(), 'pageId')
            ->willReturnCallback(static fn (array $rows): array => array_map(static fn (array $row): array => $row + ['site' => 'Lumen Pro'], $rows));

        $provider = new SearchConsoleOpportunitiesDataProvider($summaryRepository, $siteResolver, $pageRepository, $siteLabelResolver);

        self::assertSame('Lumen Pro', $provider->getOpportunities()[0]['site']);
    }
}
