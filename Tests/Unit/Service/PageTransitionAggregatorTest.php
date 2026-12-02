<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\Service;

use Datamints\Analytics\Service\PageTransitionAggregator;
use PHPUnit\Framework\TestCase;

class PageTransitionAggregatorTest extends TestCase
{
    /**
     * @test
     */
    public function returnsEmptyArrayForEmptyInput(): void
    {
        $subject = new PageTransitionAggregator();

        self::assertSame([], $subject->buildTransitions([]));
    }

    /**
     * @test
     */
    public function buildsConsecutivePairsAndAFinalExitTransition(): void
    {
        $subject = new PageTransitionAggregator();

        $transitions = $subject->buildTransitions([
            ['visitor_hash' => 'v1', 'page_id' => 1, 'request_time' => 100],
            ['visitor_hash' => 'v1', 'page_id' => 2, 'request_time' => 200],
            ['visitor_hash' => 'v1', 'page_id' => 3, 'request_time' => 300],
        ]);

        self::assertSame(
            [
                ['from_page_id' => 1, 'to_page_id' => 2, 'hits' => 1],
                ['from_page_id' => 2, 'to_page_id' => 3, 'hits' => 1],
                ['from_page_id' => 3, 'to_page_id' => 0, 'hits' => 1],
            ],
            $transitions
        );
    }

    /**
     * @test
     */
    public function ordersByRequestTimeNotInputOrder(): void
    {
        $subject = new PageTransitionAggregator();

        $transitions = $subject->buildTransitions([
            ['visitor_hash' => 'v1', 'page_id' => 2, 'request_time' => 200],
            ['visitor_hash' => 'v1', 'page_id' => 1, 'request_time' => 100],
        ]);

        self::assertSame(
            [
                ['from_page_id' => 1, 'to_page_id' => 2, 'hits' => 1],
                ['from_page_id' => 2, 'to_page_id' => 0, 'hits' => 1],
            ],
            $transitions
        );
    }

    /**
     * @test
     */
    public function collapsesConsecutiveReloadsOfTheSamePage(): void
    {
        $subject = new PageTransitionAggregator();

        $transitions = $subject->buildTransitions([
            ['visitor_hash' => 'v1', 'page_id' => 1, 'request_time' => 100],
            ['visitor_hash' => 'v1', 'page_id' => 1, 'request_time' => 110],
            ['visitor_hash' => 'v1', 'page_id' => 2, 'request_time' => 200],
        ]);

        self::assertSame(
            [
                ['from_page_id' => 1, 'to_page_id' => 2, 'hits' => 1],
                ['from_page_id' => 2, 'to_page_id' => 0, 'hits' => 1],
            ],
            $transitions
        );
    }

    /**
     * @test
     */
    public function aSingleEventOnlyProducesAnExitTransition(): void
    {
        $subject = new PageTransitionAggregator();

        $transitions = $subject->buildTransitions([
            ['visitor_hash' => 'v1', 'page_id' => 5, 'request_time' => 100],
        ]);

        self::assertSame(
            [
                ['from_page_id' => 5, 'to_page_id' => 0, 'hits' => 1],
            ],
            $transitions
        );
    }

    /**
     * @test
     */
    public function keepsDifferentVisitorsSeparateAndSumsHitsAcrossVisitors(): void
    {
        $subject = new PageTransitionAggregator();

        $transitions = $subject->buildTransitions([
            ['visitor_hash' => 'v1', 'page_id' => 1, 'request_time' => 100],
            ['visitor_hash' => 'v1', 'page_id' => 2, 'request_time' => 200],
            ['visitor_hash' => 'v2', 'page_id' => 1, 'request_time' => 150],
            ['visitor_hash' => 'v2', 'page_id' => 2, 'request_time' => 250],
        ]);

        self::assertSame(
            [
                ['from_page_id' => 1, 'to_page_id' => 2, 'hits' => 2],
                ['from_page_id' => 2, 'to_page_id' => 0, 'hits' => 2],
            ],
            $transitions
        );
    }

    /**
     * @test
     */
    public function buildEntryPageStatsReturnsEmptyArrayForEmptyInput(): void
    {
        $subject = new PageTransitionAggregator();

        self::assertSame([], $subject->buildEntryPageStats([]));
    }

    /**
     * @test
     */
    public function buildEntryPageStatsCountsSessionsAndBouncesPerEntryPage(): void
    {
        $subject = new PageTransitionAggregator();

        $stats = $subject->buildEntryPageStats([
            ['visitor_hash' => 'v1', 'page_id' => 1, 'request_time' => 100],
            ['visitor_hash' => 'v1', 'page_id' => 2, 'request_time' => 200],
            ['visitor_hash' => 'v2', 'page_id' => 1, 'request_time' => 150],
        ]);

        self::assertSame(['sessions' => 2, 'bounces' => 1], $stats[1]);
    }

    /**
     * @test
     */
    public function buildEntryPageStatsDoesNotCountAReloadOfTheEntryPageAsASecondPage(): void
    {
        $subject = new PageTransitionAggregator();

        $stats = $subject->buildEntryPageStats([
            ['visitor_hash' => 'v1', 'page_id' => 5, 'request_time' => 100],
            ['visitor_hash' => 'v1', 'page_id' => 5, 'request_time' => 110],
        ]);

        self::assertSame(['sessions' => 1, 'bounces' => 1], $stats[5]);
    }

    /**
     * @test
     */
    public function buildEntryPageStatsCountsAMultiPageVisitorAsANonBounceSessionOnly(): void
    {
        $subject = new PageTransitionAggregator();

        $stats = $subject->buildEntryPageStats([
            ['visitor_hash' => 'v1', 'page_id' => 5, 'request_time' => 100],
            ['visitor_hash' => 'v1', 'page_id' => 6, 'request_time' => 110],
        ]);

        self::assertSame(['sessions' => 1, 'bounces' => 0], $stats[5]);
    }
}
