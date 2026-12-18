<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\Service;

use Datamints\Analytics\Service\ReferrerClassifier;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ReferrerClassifierTest extends TestCase
{
    private ReferrerClassifier $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new ReferrerClassifier();
    }

    #[Test]
    public function nullReferrerIsDirect(): void
    {
        self::assertSame(['type' => 'direct', 'host' => null], $this->subject->classify(null, 'www.example.com'));
    }

    #[Test]
    public function sameHostIsInternal(): void
    {
        self::assertSame(
            ['type' => 'internal', 'host' => 'www.example.com'],
            $this->subject->classify('https://www.example.com/some-page', 'www.example.com')
        );
    }

    #[Test]
    public function googleIsSearch(): void
    {
        self::assertSame(
            ['type' => 'search', 'host' => 'www.google.de'],
            $this->subject->classify('https://www.google.de/search?q=test', 'www.example.com')
        );
    }

    #[Test]
    public function linkedinIsSocial(): void
    {
        self::assertSame(
            ['type' => 'social', 'host' => 'www.linkedin.com'],
            $this->subject->classify('https://www.linkedin.com/feed', 'www.example.com')
        );
    }

    #[Test]
    public function unknownHostIsExternal(): void
    {
        self::assertSame(
            ['type' => 'external', 'host' => 'some-other-site.de'],
            $this->subject->classify('https://some-other-site.de/article', 'www.example.com')
        );
    }

    #[Test]
    public function chatgptReferrerIsAi(): void
    {
        self::assertSame(
            ['type' => 'ai', 'host' => 'chatgpt.com'],
            $this->subject->classify('https://chatgpt.com/', 'www.example.com')
        );
    }

    #[Test]
    public function geminiIsAiNotSearch(): void
    {
        self::assertSame(
            ['type' => 'ai', 'host' => 'gemini.google.com'],
            $this->subject->classify('https://gemini.google.com/app', 'www.example.com')
        );
    }

    #[Test]
    public function hostSuffixOnly(): void
    {
        self::assertSame(
            'external',
            $this->subject->classify('https://notchatgpt.com.evil.de/', 'www.example.com')['type']
        );
        self::assertSame(
            ['type' => 'ai', 'host' => 'sub.perplexity.ai'],
            $this->subject->classify('https://sub.perplexity.ai/', 'www.example.com')
        );
    }

    #[Test]
    public function utmSourceWithoutReferrer(): void
    {
        self::assertSame(
            ['type' => 'ai', 'host' => 'chatgpt.com'],
            $this->subject->classify(null, 'www.example.com', 'chatgpt.com')
        );
    }

    #[Test]
    public function utmSourceUnknownKeepsDirect(): void
    {
        self::assertSame(
            ['type' => 'direct', 'host' => null],
            $this->subject->classify(null, 'www.example.com', 'newsletter')
        );
    }

    #[Test]
    public function utmSourceDoesNotOverrideInternal(): void
    {
        self::assertSame(
            ['type' => 'internal', 'host' => 'www.example.com'],
            $this->subject->classify('https://www.example.com/a', 'www.example.com', 'chatgpt.com')
        );
    }

    #[Test]
    public function socialHostsMatchOnHostBoundary(): void
    {
        foreach (['t.co', 'x.com', 'www.x.com'] as $host) {
            self::assertSame('social', $this->subject->classify('https://' . $host . '/a', 'www.example.com')['type'], $host);
        }
        foreach (['box.com', 'microsoft.com', 'dropbox.com', 'notx.com'] as $host) {
            self::assertSame('external', $this->subject->classify('https://' . $host . '/a', 'www.example.com')['type'], $host);
        }
    }
}
