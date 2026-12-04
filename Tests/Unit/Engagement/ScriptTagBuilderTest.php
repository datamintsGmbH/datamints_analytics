<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\Engagement;

use Datamints\Analytics\Configuration\EngagementSettings;
use Datamints\Analytics\Engagement\ScriptTagBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Settings\Settings;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;

final class ScriptTagBuilderTest extends TestCase
{
    private const ENDPOINT = '/_analytics/collect';

    private function settings(string $mode, string $service = '', string $attributes = '', array $modules = ['engagement', 'events']): EngagementSettings
    {
        $site = new Site('main', 1, [
            'base' => 'https://www.example.com/',
            'analytics' => ['enabled' => true],
        ], SiteSettings::create(new Settings([
            'analytics.engagement.enabled' => true,
            'analytics.engagement.modules' => $modules,
            'analytics.engagement.consentMode' => $mode,
            'analytics.engagement.consentService' => $service,
            'analytics.engagement.consentAttributes' => $attributes,
        ])));

        return EngagementSettings::fromSite($site);
    }

    /**
     * @return array<string,array{0:string,1:string,2:string,3:array<string,string>}>
     */
    public static function consentModes(): array
    {
        return [
            'none' => ['none', '', '', []],
            'cookiebot' => ['cookiebot', '', '', ['type' => 'text/plain', 'data-cookieconsent' => 'statistics']],
            'usercentrics' => ['usercentrics', 'Analytics Service', '', ['type' => 'text/plain', 'data-usercentrics' => 'Analytics Service']],
            'custom' => ['custom', '', 'data-ccm19="analytics" data-x="1"', ['type' => 'text/plain', 'data-ccm19' => 'analytics', 'data-x' => '1']],
            'manual' => ['manual', '', '', ['data-consent' => 'manual']],
        ];
    }

    /**
     * @param array<string,string> $expectedExtra
     */
    #[Test]
    #[DataProvider('consentModes')]
    public function consentModeProducesExactAttributes(string $mode, string $service, string $custom, array $expectedExtra): void
    {
        $attributes = ScriptTagBuilder::build($this->settings($mode, $service, $custom), self::ENDPOINT, 12, 3);

        $base = [
            'defer' => 'defer',
            'id' => 'dm-analytics',
            'data-endpoint' => self::ENDPOINT,
            'data-page-id' => '12',
            'data-language-id' => '3',
            'data-modules' => 'engagement,events',
        ];
        self::assertEquals($base + $expectedExtra, $attributes);
        self::assertEqualsCanonicalizing(array_keys($base + $expectedExtra), array_keys($attributes));
    }

    #[Test]
    public function coreAttributesAreAlwaysSet(): void
    {
        $attributes = ScriptTagBuilder::build($this->settings('none', modules: ['events']), '/de/_analytics/collect', 7, 0);

        self::assertSame('/de/_analytics/collect', $attributes['data-endpoint']);
        self::assertSame('7', $attributes['data-page-id']);
        self::assertSame('0', $attributes['data-language-id']);
        self::assertSame('events', $attributes['data-modules']);
    }

    #[Test]
    public function customAttributesCannotOverrideInternalOnes(): void
    {
        $attributes = ScriptTagBuilder::build(
            $this->settings('custom', '', 'id="evil" defer="no" data-endpoint="//evil.example/x" data-page-id="999" data-language-id="9" data-modules="all" data-consent="none" src="//evil.example/a.js" type="text/javascript" data-ok="yes"'),
            self::ENDPOINT,
            12,
            3
        );

        self::assertSame('dm-analytics', $attributes['id']);
        self::assertSame('defer', $attributes['defer']);
        self::assertSame(self::ENDPOINT, $attributes['data-endpoint']);
        self::assertSame('12', $attributes['data-page-id']);
        self::assertSame('3', $attributes['data-language-id']);
        self::assertSame('engagement,events', $attributes['data-modules']);
        self::assertArrayNotHasKey('data-consent', $attributes);
        self::assertArrayNotHasKey('src', $attributes);
        self::assertSame('text/plain', $attributes['type']);
        self::assertSame('yes', $attributes['data-ok']);
    }

    #[Test]
    public function mixedCaseOverrideAttemptsAreRejected(): void
    {
        $attributes = ScriptTagBuilder::build(
            $this->settings('custom', '', 'SRC="//evil.example/a.js" Data-Page-Id="999" ID="evil" Data-Endpoint="//evil" TYPE="text/javascript" Data-Consent="none" DEFER="no" data-ok="1"'),
            self::ENDPOINT,
            12,
            3
        );

        self::assertSame('12', $attributes['data-page-id']);
        self::assertSame('dm-analytics', $attributes['id']);
        self::assertSame(self::ENDPOINT, $attributes['data-endpoint']);
        self::assertSame('text/plain', $attributes['type']);
        self::assertSame('defer', $attributes['defer']);
        self::assertSame('1', $attributes['data-ok']);
        foreach (array_keys($attributes) as $key) {
            self::assertSame(strtolower($key), $key);
        }
        self::assertArrayNotHasKey('src', $attributes);
        self::assertArrayNotHasKey('data-consent', $attributes);
    }

    #[Test]
    public function customAttributesAreIgnoredInOtherModes(): void
    {
        $attributes = ScriptTagBuilder::build($this->settings('cookiebot', '', 'data-ccm19="x"'), self::ENDPOINT, 1, 0);

        self::assertArrayNotHasKey('data-ccm19', $attributes);
    }
}
