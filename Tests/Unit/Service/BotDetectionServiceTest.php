<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\Service;

use Datamints\Analytics\Service\BotDetectionService;
use PHPUnit\Framework\TestCase;

class BotDetectionServiceTest extends TestCase
{
    private BotDetectionService $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new BotDetectionService(__DIR__ . '/../Fixtures/crawler-user-agents-test.json');
    }

    /**
     * @test
     */
    public function detectsKnownBotUserAgent(): void
    {
        self::assertTrue($this->subject->isBot('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'));
    }

    /**
     * @test
     */
    public function doesNotFlagRegularBrowser(): void
    {
        self::assertFalse($this->subject->isBot('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'));
    }

    /**
     * @test
     */
    public function treatsEmptyUserAgentAsBot(): void
    {
        self::assertTrue($this->subject->isBot(''));
    }

    /**
     * @test
     */
    public function shippedPatternFileDetectsGooglebot(): void
    {
        $subject = new BotDetectionService(__DIR__ . '/../../../Resources/Private/Data/crawler-user-agents.json');

        self::assertTrue($subject->isBot('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'));
        self::assertFalse($subject->isBot('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15'));
    }
}
