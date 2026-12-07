<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\Dashboard;

use Datamints\Analytics\Dashboard\SearchLandingPagesDataProvider;
use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\Service\AccessibleSiteResolver;
use Datamints\Analytics\Service\PageRankingBuilder;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class SearchLandingPagesDataProviderTest extends TestCase
{
    #[Test]
    public function getRankedPagesDelegatesToPageRankingBuilderWithTop10Limit(): void
    {
        $siteResolver = $this->createStub(AccessibleSiteResolver::class);
        $siteResolver->method('getAccessibleSiteIdentifiers')->willReturn(['main']);

        $summaryRepository = $this->createMock(SummaryRepository::class);
        $summaryRepository->expects(self::once())->method('getSearchLandingPageviewsForSites')
            ->with(['main'], 30)
            ->willReturn([8 => 12, 5 => 3]);

        $pageRankingBuilder = $this->createMock(PageRankingBuilder::class);
        $pageRankingBuilder->expects(self::once())->method('build')
            ->with([8 => 12, 5 => 3], false, 10)
            ->willReturn([
                ['page_id' => 8, 'title' => 'Startseite', 'slug' => '/', 'pageviews' => 12, 'sharePercent' => 100],
                ['page_id' => 5, 'title' => 'Kontakt', 'slug' => '/kontakt', 'pageviews' => 3, 'sharePercent' => 25],
            ]);

        $subject = new SearchLandingPagesDataProvider($summaryRepository, $siteResolver, $pageRankingBuilder);

        self::assertSame(
            [
                ['page_id' => 8, 'title' => 'Startseite', 'slug' => '/', 'pageviews' => 12, 'sharePercent' => 100],
                ['page_id' => 5, 'title' => 'Kontakt', 'slug' => '/kontakt', 'pageviews' => 3, 'sharePercent' => 25],
            ],
            $subject->getRankedPages()
        );
    }

    #[Test]
    public function returnsEmptyArrayWhenNoSearchTrafficFound(): void
    {
        $siteResolver = $this->createStub(AccessibleSiteResolver::class);
        $siteResolver->method('getAccessibleSiteIdentifiers')->willReturn(['main']);

        $summaryRepository = $this->createStub(SummaryRepository::class);
        $summaryRepository->method('getSearchLandingPageviewsForSites')->willReturn([]);

        $pageRankingBuilder = $this->createMock(PageRankingBuilder::class);
        $pageRankingBuilder->expects(self::once())->method('build')->with([], false, 10)->willReturn([]);

        $subject = new SearchLandingPagesDataProvider($summaryRepository, $siteResolver, $pageRankingBuilder);

        self::assertSame([], $subject->getRankedPages());
    }
}
