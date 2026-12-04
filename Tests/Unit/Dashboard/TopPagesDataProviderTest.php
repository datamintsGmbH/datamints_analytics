<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\Dashboard;

use Datamints\Analytics\Dashboard\TopPagesDataProvider;
use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\Service\AccessibleSiteResolver;
use Datamints\Analytics\Service\PageRankingBuilder;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class TopPagesDataProviderTest extends TestCase
{
    #[Test]
    public function getTopPagesDelegatesToPageRankingBuilder(): void
    {
        $siteResolver = $this->createStub(AccessibleSiteResolver::class);
        $siteResolver->method('getAccessibleSiteIdentifiers')->willReturn(['main']);

        $summaryRepository = $this->createMock(SummaryRepository::class);
        $summaryRepository->expects(self::once())->method('getTopPagesForSites')
            ->with(['main'], 7, 10)
            ->willReturn([
                ['page_id' => 8, 'pageviews' => 40],
                ['page_id' => 5, 'pageviews' => 10],
            ]);

        $pageRankingBuilder = $this->createMock(PageRankingBuilder::class);
        $pageRankingBuilder->expects(self::once())->method('build')
            ->with([8 => 40, 5 => 10])
            ->willReturn([
                ['page_id' => 8, 'title' => 'Startseite', 'slug' => '/', 'pageviews' => 40, 'sharePercent' => 100],
                ['page_id' => 5, 'title' => 'Kontakt', 'slug' => '/kontakt', 'pageviews' => 10, 'sharePercent' => 25],
            ]);

        $subject = new TopPagesDataProvider($summaryRepository, $siteResolver, $pageRankingBuilder);

        self::assertSame(
            [
                ['page_id' => 8, 'title' => 'Startseite', 'slug' => '/', 'pageviews' => 40, 'sharePercent' => 100],
                ['page_id' => 5, 'title' => 'Kontakt', 'slug' => '/kontakt', 'pageviews' => 10, 'sharePercent' => 25],
            ],
            $subject->getRankedPages()
        );
    }

    #[Test]
    public function returnsEmptyArrayWhenNoPagesFound(): void
    {
        $siteResolver = $this->createStub(AccessibleSiteResolver::class);
        $siteResolver->method('getAccessibleSiteIdentifiers')->willReturn(['main']);

        $summaryRepository = $this->createStub(SummaryRepository::class);
        $summaryRepository->method('getTopPagesForSites')->willReturn([]);

        $pageRankingBuilder = $this->createMock(PageRankingBuilder::class);
        $pageRankingBuilder->expects(self::once())->method('build')->with([])->willReturn([]);

        $subject = new TopPagesDataProvider($summaryRepository, $siteResolver, $pageRankingBuilder);

        self::assertSame([], $subject->getRankedPages());
    }
}
