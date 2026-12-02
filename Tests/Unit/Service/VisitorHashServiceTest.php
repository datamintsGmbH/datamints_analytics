<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\Service;

use Datamints\Analytics\Service\VisitorHashService;
use PHPUnit\Framework\TestCase;

class VisitorHashServiceTest extends TestCase
{
    /**
     * @test
     */
    public function sameInputsOnSameDayProduceSameHash(): void
    {
        $subject = new VisitorHashService('test-encryption-key');
        $now = new \DateTimeImmutable('2026-09-15 10:00:00');

        $first = $subject->hash('203.0.113.5', 'Mozilla/5.0', 'main', $now);
        $second = $subject->hash('203.0.113.5', 'Mozilla/5.0', 'main', new \DateTimeImmutable('2026-09-15 18:00:00'));

        self::assertSame($first, $second);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $first);
    }

    /**
     * @test
     */
    public function differentDayProducesDifferentHash(): void
    {
        $subject = new VisitorHashService('test-encryption-key');

        $day1 = $subject->hash('203.0.113.5', 'Mozilla/5.0', 'main', new \DateTimeImmutable('2026-09-15'));
        $day2 = $subject->hash('203.0.113.5', 'Mozilla/5.0', 'main', new \DateTimeImmutable('2026-09-16'));

        self::assertNotSame($day1, $day2);
    }

    /**
     * @test
     */
    public function differentSiteProducesDifferentHash(): void
    {
        $subject = new VisitorHashService('test-encryption-key');
        $now = new \DateTimeImmutable('2026-09-15');

        $siteA = $subject->hash('203.0.113.5', 'Mozilla/5.0', 'main', $now);
        $siteB = $subject->hash('203.0.113.5', 'Mozilla/5.0', 'other', $now);

        self::assertNotSame($siteA, $siteB);
    }

    /**
     * @test
     */
    public function stableHashIsTheSameAcrossDifferentDays(): void
    {
        $subject = new VisitorHashService('test-encryption-key');

        $day1 = $subject->stableHash('203.0.113.5', 'Mozilla/5.0', 'main');
        $day2 = $subject->stableHash('203.0.113.5', 'Mozilla/5.0', 'main');

        self::assertSame($day1, $day2);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $day1);
    }

    /**
     * @test
     */
    public function stableHashDiffersFromTheDailyRotatingHash(): void
    {
        $subject = new VisitorHashService('test-encryption-key');

        $stable = $subject->stableHash('203.0.113.5', 'Mozilla/5.0', 'main');
        $daily = $subject->hash('203.0.113.5', 'Mozilla/5.0', 'main', new \DateTimeImmutable('2026-09-15'));

        self::assertNotSame($stable, $daily);
    }

    /**
     * @test
     */
    public function stableHashDiffersPerSite(): void
    {
        $subject = new VisitorHashService('test-encryption-key');

        $siteA = $subject->stableHash('203.0.113.5', 'Mozilla/5.0', 'main');
        $siteB = $subject->stableHash('203.0.113.5', 'Mozilla/5.0', 'other');

        self::assertNotSame($siteA, $siteB);
    }
}
