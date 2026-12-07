<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\Configuration;

use Datamints\Analytics\Configuration\AnalyticsSiteSettings;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class AnalyticsSiteSettingsTest extends TestCase
{
    #[Test]
    public function disabledByDefaultWhenNoAnalyticsSectionExists(): void
    {
        $subject = AnalyticsSiteSettings::fromSiteConfiguration([]);

        self::assertFalse($subject->enabled);
        self::assertSame([254, 199, 4, 7], $subject->excludeDoktypes);
        self::assertSame([], $subject->excludePageIds);
    }

    #[Test]
    public function readsExplicitConfiguration(): void
    {
        $subject = AnalyticsSiteSettings::fromSiteConfiguration([
            'analytics' => [
                'enabled' => true,
                'excludeDoktypes' => ['254'],
                'excludePageIds' => ['42', '43'],
            ],
        ]);

        self::assertTrue($subject->enabled);
        self::assertSame([254], $subject->excludeDoktypes);
        self::assertSame([42, 43], $subject->excludePageIds);
    }

    #[Test]
    public function fromSiteConfigurationReadsSearchConsoleProperty(): void
    {
        $settings = AnalyticsSiteSettings::fromSiteConfiguration([
            'analytics' => ['enabled' => true, 'searchConsole' => ['property' => 'sc-domain:example.de']],
        ]);
        self::assertSame('sc-domain:example.de', $settings->searchConsoleProperty);
    }

    #[Test]
    public function fromSiteConfigurationDefaultsSearchConsolePropertyToNull(): void
    {
        $settings = AnalyticsSiteSettings::fromSiteConfiguration(['analytics' => ['enabled' => true]]);
        self::assertNull($settings->searchConsoleProperty);
    }
}
