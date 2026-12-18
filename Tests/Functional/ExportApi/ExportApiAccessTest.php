<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\ExportApi;

use Datamints\Analytics\ExportApi\ExportApiAccess;
use PHPUnit\Framework\Attributes\Test;
use Psr\Clock\ClockInterface;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class ExportApiAccessTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['dashboard', 'scheduler'];

    protected array $testExtensionsToLoad = ['typo3conf/ext/datamints_analytics'];

    private function access(int $now = 1_700_000_000): ExportApiAccess
    {
        $clock = new class($now) implements ClockInterface {
            public function __construct(private int $now) {}

            public function now(): \DateTimeImmutable
            {
                return new \DateTimeImmutable('@' . $this->now);
            }
        };

        return new ExportApiAccess(GeneralUtility::makeInstance(Registry::class), $clock);
    }

    #[Test]
    public function isOffByDefault(): void
    {
        $access = $this->access();
        self::assertNull($access->get('main'));
        self::assertFalse($access->verify('main', 'anything'));
    }

    #[Test]
    public function enableStoresOnlyTheHashAndReturnsTheToken(): void
    {
        $access = $this->access();
        $token = $access->enable('main', 'admin');

        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        $state = $access->get('main');
        self::assertNotNull($state);
        self::assertNotSame($token, $state->tokenHash);
        self::assertSame(hash('sha256', $token), $state->tokenHash);
        self::assertSame('admin', $state->createdBy);
        self::assertSame(1_700_000_000, $state->createdAt);
        self::assertTrue($access->verify('main', $token));
        self::assertFalse($access->verify('main', 'wrong'));
        self::assertFalse($access->verify('other', $token));

        $raw = GeneralUtility::makeInstance(Registry::class)->get('datamints_analytics', 'api:main');
        self::assertStringNotContainsString($token, serialize($raw));
    }

    #[Test]
    public function rotateInvalidatesOldTokenAndKeepsIpList(): void
    {
        $access = $this->access();
        $old = $access->enable('main', 'admin');
        $access->setAllowedIps('main', '1.2.3.4');
        $new = $access->rotate('main', 'admin');

        self::assertNotSame($old, $new);
        self::assertFalse($access->verify('main', $old));
        self::assertTrue($access->verify('main', $new));
        self::assertSame('1.2.3.4', $access->get('main')->allowedIps);
    }

    #[Test]
    public function enableWhenAlreadyActiveRotates(): void
    {
        $access = $this->access();
        $old = $access->enable('main', 'admin');
        $new = $access->enable('main', 'admin');

        self::assertFalse($access->verify('main', $old));
        self::assertTrue($access->verify('main', $new));
    }

    #[Test]
    public function disableRemovesAccess(): void
    {
        $access = $this->access();
        $token = $access->enable('main', 'admin');
        $access->disable('main');

        self::assertNull($access->get('main'));
        self::assertFalse($access->verify('main', $token));
    }

    #[Test]
    public function setAllowedIpsAcceptsIpsAndCidrAndNormalizes(): void
    {
        $access = $this->access();
        $access->enable('main', 'admin');
        $access->setAllowedIps('main', ' 1.2.3.4,10.0.0.0/8 , ::1,2001:db8::/32 ');

        self::assertSame('1.2.3.4, 10.0.0.0/8, ::1, 2001:db8::/32', $access->get('main')->allowedIps);

        $access->setAllowedIps('main', '');
        self::assertSame('', $access->get('main')->allowedIps);
    }

    #[Test]
    public function setAllowedIpsRejectsInvalidEntries(): void
    {
        $access = $this->access();
        $access->enable('main', 'admin');
        foreach (['foo', '1.2.3.4, bar', '10.0.0.0/33', '::1/129', '10.0.0.0/x', '1.2.3.4/'] as $bad) {
            try {
                $access->setAllowedIps('main', $bad);
                self::fail('Expected exception for "' . $bad . '"');
            } catch (\InvalidArgumentException) {
                // expected
            }
        }
        self::assertSame('', $access->get('main')->allowedIps);
    }

    #[Test]
    public function updatesOnDisabledSiteThrow(): void
    {
        $access = $this->access();
        $this->expectException(\RuntimeException::class);
        $access->setAllowedIps('main', '1.2.3.4');
    }

    #[Test]
    public function recordAccessStoresTimeAndIp(): void
    {
        $access = $this->access(1_700_000_500);
        $access->enable('main', 'admin');
        $access->recordAccess('main', '203.0.113.9');

        $state = $access->get('main');
        self::assertSame(1_700_000_500, $state->lastAccessAt);
        self::assertSame('203.0.113.9', $state->lastAccessIp);
    }

    #[Test]
    public function malformedRegistryEntryCountsAsOff(): void
    {
        GeneralUtility::makeInstance(Registry::class)->set('datamints_analytics', 'api:main', 'garbage');
        self::assertNull($this->access()->get('main'));
    }
}
