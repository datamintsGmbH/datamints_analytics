<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\Dashboard;

use Datamints\Analytics\Dashboard\SearchConsoleTopQueriesDataProvider;
use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\Service\AccessibleSiteResolver;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class SearchConsoleTopQueriesDataProviderTest extends TestCase
{
    #[Test]
    public function getQueriesReturnsSiteWideTopQueriesSortedByClicks(): void
    {
        $siteResolver = $this->createStub(AccessibleSiteResolver::class);
        $siteResolver->method('getAccessibleSiteIdentifiers')->willReturn(['main']);

        $summaryRepository = $this->createMock(SummaryRepository::class);
        $summaryRepository->expects(self::once())->method('getTopSearchQueriesSiteWide')
            ->with(['main'], 28, 10)
            ->willReturn([
                ['query' => 'hut weilheim', 'clicks' => 10, 'impressions' => 100, 'ctr' => 0.1, 'position' => 2.0],
            ]);

        $provider = new SearchConsoleTopQueriesDataProvider($summaryRepository, $siteResolver);

        self::assertSame('hut weilheim', $provider->getQueries()[0]['query']);
    }

    #[Test]
    public function getQueriesReturnsEmptyArrayWhenNoData(): void
    {
        $siteResolver = $this->createStub(AccessibleSiteResolver::class);
        $siteResolver->method('getAccessibleSiteIdentifiers')->willReturn(['main']);

        $summaryRepository = $this->createStub(SummaryRepository::class);
        $summaryRepository->method('getTopSearchQueriesSiteWide')->willReturn([]);

        $provider = new SearchConsoleTopQueriesDataProvider($summaryRepository, $siteResolver);

        self::assertSame([], $provider->getQueries());
    }
}
