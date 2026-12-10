<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\Service;

use Datamints\Analytics\Domain\Repository\PageRepository;
use Datamints\Analytics\Service\PageRankingBuilder;
use Datamints\Analytics\Service\SiteLabelResolver;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class PageRankingBuilderTest extends TestCase
{
    #[Test]
    public function buildsSortedRowsWithShare(): void
    {
        $pageRepository = $this->createStub(PageRepository::class);
        $pageRepository->method('getTitleAndSlug')
            ->willReturnMap([
                [8, ['title' => 'Startseite', 'slug' => '/']],
                [5, ['title' => 'Kontakt', 'slug' => '/kontakt']],
            ]);

        $subject = new PageRankingBuilder($pageRepository);

        // Intentionally passed in ascending order to prove the builder re-sorts.
        $rows = $subject->build([5 => 10, 8 => 40]);

        self::assertSame(
            [
                ['page_id' => 8, 'title' => 'Startseite', 'slug' => '/', 'pageviews' => 40, 'sharePercent' => 100],
                ['page_id' => 5, 'title' => 'Kontakt', 'slug' => '/kontakt', 'pageviews' => 10, 'sharePercent' => 25],
            ],
            $rows
        );
    }

    #[Test]
    public function returnsEmptyArrayForEmptyInput(): void
    {
        $pageRepository = $this->createStub(PageRepository::class);
        $subject = new PageRankingBuilder($pageRepository);

        self::assertSame([], $subject->build([]));
    }

    #[Test]
    public function zeroPageviewsEverywhereYieldsZeroSharePercent(): void
    {
        $pageRepository = $this->createStub(PageRepository::class);
        $pageRepository->method('getTitleAndSlug')
            ->willReturnMap([
                [2, ['title' => 'A', 'slug' => '/a']],
                [3, ['title' => 'B', 'slug' => '/b']],
            ]);

        $subject = new PageRankingBuilder($pageRepository);

        $rows = $subject->build([2 => 0, 3 => 0]);

        self::assertSame(0, $rows[0]['sharePercent']);
        self::assertSame(0, $rows[1]['sharePercent']);
    }

    #[Test]
    public function ascendingModeSortsLowestFirst(): void
    {
        $pageRepository = $this->createStub(PageRepository::class);
        $pageRepository->method('getTitleAndSlug')
            ->willReturnMap([
                [8, ['title' => 'Startseite', 'slug' => '/']],
                [5, ['title' => 'Kontakt', 'slug' => '/kontakt']],
                [3, ['title' => 'Impressum', 'slug' => '/impressum']],
            ]);

        $subject = new PageRankingBuilder($pageRepository);

        $rows = $subject->build([8 => 40, 5 => 10, 3 => 0], true);

        self::assertSame([3, 5, 8], array_column($rows, 'page_id'));
    }

    #[Test]
    public function limitRestrictsResultCountAfterSorting(): void
    {
        $pageRepository = $this->createStub(PageRepository::class);
        $pageRepository->method('getTitleAndSlug')
            ->willReturnMap([
                [8, ['title' => 'Startseite', 'slug' => '/']],
                [5, ['title' => 'Kontakt', 'slug' => '/kontakt']],
                [3, ['title' => 'Impressum', 'slug' => '/impressum']],
            ]);

        $subject = new PageRankingBuilder($pageRepository);

        $rows = $subject->build([8 => 40, 5 => 10, 3 => 0], false, 2);

        self::assertSame([8, 5], array_column($rows, 'page_id'));
    }

    #[Test]
    public function buildAndGrowthRankingLabelPagesWithTheirSite(): void
    {
        $pageRepository = $this->createStub(PageRepository::class);
        $pageRepository->method('getTitleAndSlug')->willReturn(['title' => 'Kontakt', 'slug' => '/kontakt']);
        $siteLabelResolver = $this->createStub(SiteLabelResolver::class);
        $siteLabelResolver->method('labelPagesIfMixed')->willReturnCallback(
            static fn (array $rows): array => array_map(static fn (array $row): array => $row + ['site' => 'Site ' . $row['page_id']], $rows)
        );
        $subject = new PageRankingBuilder($pageRepository, $siteLabelResolver);

        self::assertSame(['Site 5', 'Site 8'], array_column($subject->build([5 => 40, 8 => 10]), 'site'));
        self::assertSame(['Site 5'], array_column($subject->buildGrowthRanking([5 => 20], [5 => 40], 10), 'site'));
    }

    #[Test]
    public function buildSkipsSiteLabelsForListsWithinOneSite(): void
    {
        $pageRepository = $this->createStub(PageRepository::class);
        $pageRepository->method('getTitleAndSlug')->willReturn(['title' => 'Kontakt', 'slug' => '/kontakt']);
        $siteLabelResolver = $this->createMock(SiteLabelResolver::class);
        $siteLabelResolver->expects(self::never())->method('labelPagesIfMixed');
        $subject = new PageRankingBuilder($pageRepository, $siteLabelResolver);

        self::assertSame([5], array_column($subject->build([5 => 40], false, null, false), 'page_id'));
    }
}
