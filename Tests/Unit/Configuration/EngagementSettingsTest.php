<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\Configuration;

use Datamints\Analytics\Configuration\EngagementSettings;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Settings\Settings;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;

class EngagementSettingsTest extends TestCase
{
    private function site(bool $siteEnabled, ?array $engagement): Site
    {
        // Like production (SiteSettings::create): list values stay arrays under their identifier.
        $flat = [];
        foreach ($engagement ?? [] as $key => $value) {
            $flat['analytics.engagement.' . $key] = $value;
        }
        return new Site(
            'main',
            1,
            ['analytics' => ['enabled' => $siteEnabled]],
            SiteSettings::create(new Settings($flat))
        );
    }

    #[Test]
    public function disabledWhenSiteAnalyticsDisabled(): void
    {
        self::assertFalse(EngagementSettings::fromSite($this->site(false, ['enabled' => true]))->enabled);
    }

    #[Test]
    public function disabledWhenSetNotIncluded(): void
    {
        $subject = EngagementSettings::fromSite($this->site(true, null));

        self::assertFalse($subject->enabled);
        self::assertSame(['engagement', 'events'], $subject->modules);
        self::assertSame('manual', $subject->consentMode);
        self::assertSame('', $subject->consentService);
        self::assertSame([], $subject->consentAttributes);
        self::assertSame(50, $subject->maxEventTypesPerDay);
    }

    #[Test]
    public function enabledWithBothFlags(): void
    {
        $subject = EngagementSettings::fromSite($this->site(true, [
            'enabled' => true,
            'modules' => ['events'],
            'consentMode' => 'cookiebot',
            'consentService' => 'statistics',
            'maxEventTypesPerDay' => '20',
        ]));

        self::assertTrue($subject->enabled);
        self::assertSame(['events'], $subject->modules);
        self::assertSame('cookiebot', $subject->consentMode);
        self::assertSame('statistics', $subject->consentService);
        self::assertSame(20, $subject->maxEventTypesPerDay);
    }

    #[Test]
    public function unknownConsentModeFallsBackToManual(): void
    {
        $subject = EngagementSettings::fromSite($this->site(true, ['enabled' => true, 'consentMode' => 'bogus']));

        self::assertSame('manual', $subject->consentMode);
    }

    #[Test]
    public function parsesCustomConsentAttributes(): void
    {
        $subject = EngagementSettings::fromSite($this->site(true, [
            'enabled' => true,
            'consentAttributes' => 'data-ccm-loader-group="stats" data-x="1"',
        ]));

        self::assertSame(['data-ccm-loader-group' => 'stats', 'data-x' => '1'], $subject->consentAttributes);
    }

    #[Test]
    public function dropsInvalidAttributeNames(): void
    {
        $subject = EngagementSettings::fromSite($this->site(true, [
            'enabled' => true,
            'consentAttributes' => 'onload="x" src="y" type="z" 1bad="a" Up="b" ok-1="fine" data-a="b"',
        ]));

        self::assertSame(['ok-1' => 'fine', 'data-a' => 'b'], $subject->consentAttributes);
    }

    #[Test]
    public function unknownModulesAreDropped(): void
    {
        $subject = EngagementSettings::fromSite($this->site(true, [
            'enabled' => true,
            'modules' => ['engagement', 'bogus', 'events'],
        ]));

        self::assertSame(['engagement', 'events'], $subject->modules);
    }
}
