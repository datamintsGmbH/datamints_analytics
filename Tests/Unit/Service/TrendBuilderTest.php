<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\Service;

use Datamints\Analytics\Service\TrendBuilder;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class TrendBuilderTest extends TestCase
{
    private TrendBuilder $subject;

    protected function setUp(): void
    {
        $this->subject = new TrendBuilder();
    }

    #[Test]
    public function relativeReportsIncreaseAsPositive(): void
    {
        self::assertSame(
            ['label' => '+12 %', 'direction' => 'up', 'sentiment' => 'positive'],
            $this->subject->relative(112, 100)
        );
    }

    #[Test]
    public function relativeUsesRealMinusSignForDecrease(): void
    {
        self::assertSame(
            ['label' => "\u{2212}10 %", 'direction' => 'down', 'sentiment' => 'negative'],
            $this->subject->relative(90, 100)
        );
    }

    #[Test]
    public function relativeIsNullWithoutPreviousValue(): void
    {
        self::assertNull($this->subject->relative(5, 0));
    }

    #[Test]
    public function relativeReportsUnchangedAsFlat(): void
    {
        self::assertSame(
            ['label' => '±0 %', 'direction' => 'flat', 'sentiment' => 'neutral'],
            $this->subject->relative(100, 100)
        );
    }

    #[Test]
    public function pointsReportsFallingBounceRateAsPositive(): void
    {
        self::assertSame(
            ['label' => "\u{2212}3,3 Pp.", 'direction' => 'down', 'sentiment' => 'positive'],
            $this->subject->points(41.2, 44.5, false)
        );
    }

    #[Test]
    public function relativeOfNullableIsNullWhenCurrentIsMissing(): void
    {
        self::assertNull($this->subject->relativeOfNullable(null, 10));
    }
}
