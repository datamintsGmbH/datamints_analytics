<?php

declare(strict_types=1);

namespace Datamints\Analytics\Configuration;

use TYPO3\CMS\Core\Site\Entity\Site;

final class EngagementSettings
{
    private const ALLOWED_MODULES = ['engagement', 'events'];
    private const ALLOWED_CONSENT_MODES = ['none', 'cookiebot', 'usercentrics', 'custom', 'manual'];
    private const FORBIDDEN_ATTRIBUTES = ['src', 'type'];

    /**
     * @param string[] $modules
     * @param array<string,string> $consentAttributes
     */
    private function __construct(
        public readonly bool $enabled,
        public readonly array $modules,
        public readonly string $consentMode,
        public readonly string $consentService,
        public readonly array $consentAttributes,
        public readonly int $maxEventTypesPerDay,
    ) {}

    public static function fromSite(Site $site): self
    {
        $settings = $site->getSettings();
        $siteEnabled = AnalyticsSiteSettings::fromSiteConfiguration($site->getConfiguration())->enabled;

        $modules = $settings->get('analytics.engagement.modules');
        $modules = is_array($modules)
            ? array_values(array_intersect(self::ALLOWED_MODULES, array_map('strval', $modules)))
            : self::ALLOWED_MODULES;

        $consentMode = (string)$settings->get('analytics.engagement.consentMode', 'manual');
        if (!in_array($consentMode, self::ALLOWED_CONSENT_MODES, true)) {
            $consentMode = 'manual';
        }

        $max = $settings->get('analytics.engagement.maxEventTypesPerDay');

        return new self(
            $siteEnabled && (bool)$settings->get('analytics.engagement.enabled', false),
            $modules,
            $consentMode,
            (string)$settings->get('analytics.engagement.consentService', ''),
            self::parseAttributes((string)$settings->get('analytics.engagement.consentAttributes', '')),
            is_numeric($max) ? (int)$max : 50,
        );
    }

    /**
     * @return array<string,string>
     */
    private static function parseAttributes(string $raw): array
    {
        $result = [];
        if (preg_match_all('/([^\s=]+)="([^"]*)"/', $raw, $matches, PREG_SET_ORDER) === false) {
            return [];
        }
        foreach ($matches as $match) {
            $name = $match[1];
            if (
                preg_match('/^[a-z][a-z0-9-]*$/', $name) !== 1
                || str_starts_with($name, 'on')
                || in_array($name, self::FORBIDDEN_ATTRIBUTES, true)
            ) {
                continue;
            }
            $result[$name] = $match[2];
        }
        return $result;
    }
}
