<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\Service;

use Datamints\Analytics\Service\PageTransitionAggregator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class PageTransitionAggregatorTest extends TestCase
{
    #[Test]
    public function returnsEmptyArrayForEmptyInput(): void
    {
        $subject = new PageTransitionAggregator();

        self::assertSame([], $subject->buildTransitions([]));
    }

    #[Test]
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

    #[Test]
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

    #[Test]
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

    #[Test]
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

    #[Test]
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

    #[Test]
    public function buildEntryPageStatsReturnsEmptyArrayForEmptyInput(): void
    {
        $subject = new PageTransitionAggregator();

        self::assertSame([], $subject->buildEntryPageStats([]));
    }

    #[Test]
    public function buildEntryPageStatsCountsSessionsAndBouncesPerEntryPage(): void
    {
        $subject = new PageTransitionAggregator();

        $stats = $subject->buildEntryPageStats([
            ['visitor_hash' => 'v1', 'page_id' => 1, 'request_time' => 100],
            ['visitor_hash' => 'v1', 'page_id' => 2, 'request_time' => 200],
            ['visitor_hash' => 'v2', 'page_id' => 1, 'request_time' => 150],
        ]);

        self::assertSame(['sessions' => 2, 'bounces' => 1, 'sessions_measured' => 0, 'bounces_measured' => 0, 'bounces_engaged' => 0], $stats[1]);
    }

    #[Test]
    public function buildEntryPageStatsDoesNotCountAReloadOfTheEntryPageAsASecondPage(): void
    {
        $subject = new PageTransitionAggregator();

        $stats = $subject->buildEntryPageStats([
            ['visitor_hash' => 'v1', 'page_id' => 5, 'request_time' => 100],
            ['visitor_hash' => 'v1', 'page_id' => 5, 'request_time' => 110],
        ]);

        self::assertSame(['sessions' => 1, 'bounces' => 1, 'sessions_measured' => 0, 'bounces_measured' => 0, 'bounces_engaged' => 0], $stats[5]);
    }

    #[Test]
    public function buildEntryPageStatsCountsAMultiPageVisitorAsANonBounceSessionOnly(): void
    {
        $subject = new PageTransitionAggregator();

        $stats = $subject->buildEntryPageStats([
            ['visitor_hash' => 'v1', 'page_id' => 5, 'request_time' => 100],
            ['visitor_hash' => 'v1', 'page_id' => 6, 'request_time' => 110],
        ]);

        self::assertSame(['sessions' => 1, 'bounces' => 0, 'sessions_measured' => 0, 'bounces_measured' => 0, 'bounces_engaged' => 0], $stats[5]);
    }

    #[Test]
    public function entryStatsCountMeasuredAndEngagedBounces(): void
    {
        $subject = new PageTransitionAggregator();

        $stats = $subject->buildEntryPageStats([
            // bounce without beacon
            ['visitor_hash' => 'v1', 'page_id' => 1, 'request_time' => 100],
            // bounce with 40 s -> engaged
            ['visitor_hash' => 'v2', 'page_id' => 1, 'request_time' => 100, 'engaged_ms' => 40000, 'max_scroll' => 10],
            // bounce with 10 s and 80 % -> engaged
            ['visitor_hash' => 'v3', 'page_id' => 1, 'request_time' => 100, 'engaged_ms' => 10000, 'max_scroll' => 80],
            // bounce with 10 s and 50 % -> measured only
            ['visitor_hash' => 'v4', 'page_id' => 1, 'request_time' => 100, 'engaged_ms' => 10000, 'max_scroll' => 50],
            // multi-page session with beacon on the entry page
            ['visitor_hash' => 'v5', 'page_id' => 1, 'request_time' => 100, 'engaged_ms' => 5000, 'max_scroll' => 0],
            ['visitor_hash' => 'v5', 'page_id' => 2, 'request_time' => 200],
        ]);

        self::assertSame(
            ['sessions' => 5, 'bounces' => 4, 'sessions_measured' => 4, 'bounces_measured' => 3, 'bounces_engaged' => 2],
            $stats[1]
        );
    }

    #[Test]
    public function entryStatsTakeMaxOverCollapsedReloadsOfTheEntryPage(): void
    {
        $subject = new PageTransitionAggregator();

        $stats = $subject->buildEntryPageStats([
            ['visitor_hash' => 'v1', 'page_id' => 1, 'request_time' => 100],
            ['visitor_hash' => 'v1', 'page_id' => 1, 'request_time' => 110, 'engaged_ms' => 31000, 'max_scroll' => 0],
        ]);

        self::assertSame(
            ['sessions' => 1, 'bounces' => 1, 'sessions_measured' => 1, 'bounces_measured' => 1, 'bounces_engaged' => 1],
            $stats[1]
        );
    }

    #[Test]
    public function entryStatsIgnoreBeaconOfLaterPagesForMeasuredState(): void
    {
        $subject = new PageTransitionAggregator();

        $stats = $subject->buildEntryPageStats([
            ['visitor_hash' => 'v1', 'page_id' => 1, 'request_time' => 100],
            ['visitor_hash' => 'v1', 'page_id' => 2, 'request_time' => 200, 'engaged_ms' => 50000, 'max_scroll' => 100],
        ]);

        self::assertSame(0, $stats[1]['sessions_measured']);
    }
}
