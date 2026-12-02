<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\Service;

use Datamints\Analytics\Domain\Repository\PageRepository;
use Datamints\Analytics\Service\PageRankingBuilder;
use PHPUnit\Framework\TestCase;

class PageRankingBuilderTest extends TestCase
{
    /**
     * @test
     */
    public function buildsSortedRowsWithShare(): void
    {
        $pageRepository = $this->createMock(PageRepository::class);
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

    /**
     * @test
     */
    public function returnsEmptyArrayForEmptyInput(): void
    {
        $pageRepository = $this->createMock(PageRepository::class);
        $subject = new PageRankingBuilder($pageRepository);

        self::assertSame([], $subject->build([]));
    }

    /**
     * @test
     */
    public function zeroPageviewsEverywhereYieldsZeroSharePercent(): void
    {
        $pageRepository = $this->createMock(PageRepository::class);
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

    /**
     * @test
     */
    public function ascendingModeSortsLowestFirst(): void
    {
        $pageRepository = $this->createMock(PageRepository::class);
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

    /**
     * @test
     */
    public function limitRestrictsResultCountAfterSorting(): void
    {
        $pageRepository = $this->createMock(PageRepository::class);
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
}
