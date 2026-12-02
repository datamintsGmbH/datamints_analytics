<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\Service;

use Datamints\Analytics\Service\ReferrerClassifier;
use PHPUnit\Framework\TestCase;

class ReferrerClassifierTest extends TestCase
{
    private ReferrerClassifier $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new ReferrerClassifier();
    }

    /**
     * @test
     */
    public function nullReferrerIsDirect(): void
    {
        self::assertSame(['type' => 'direct', 'host' => null], $this->subject->classify(null, 'www.example.com'));
    }

    /**
     * @test
     */
    public function sameHostIsInternal(): void
    {
        self::assertSame(
            ['type' => 'internal', 'host' => 'www.example.com'],
            $this->subject->classify('https://www.example.com/some-page', 'www.example.com')
        );
    }

    /**
     * @test
     */
    public function googleIsSearch(): void
    {
        self::assertSame(
            ['type' => 'search', 'host' => 'www.google.de'],
            $this->subject->classify('https://www.google.de/search?q=test', 'www.example.com')
        );
    }

    /**
     * @test
     */
    public function linkedinIsSocial(): void
    {
        self::assertSame(
            ['type' => 'social', 'host' => 'www.linkedin.com'],
            $this->subject->classify('https://www.linkedin.com/feed', 'www.example.com')
        );
    }

    /**
     * @test
     */
    public function unknownHostIsExternal(): void
    {
        self::assertSame(
            ['type' => 'external', 'host' => 'some-other-site.de'],
            $this->subject->classify('https://some-other-site.de/article', 'www.example.com')
        );
    }
}
