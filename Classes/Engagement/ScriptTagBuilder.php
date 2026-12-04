<?php

declare(strict_types=1);

namespace Datamints\Analytics\Engagement;

use Datamints\Analytics\Configuration\EngagementSettings;

/**
 * Builds the attributes of the engagement script tag. The consent mode decides
 * how the tag is blocked until the visitor has agreed.
 */
final class ScriptTagBuilder
{
    private const RESERVED = ['src', 'id', 'defer', 'type', 'data-endpoint', 'data-page-id', 'data-language-id', 'data-modules', 'data-consent'];

    /**
     * @return array<string,string>
     */
    public static function build(EngagementSettings $settings, string $endpoint, int $pageId, int $languageId): array
    {
        $consent = match ($settings->consentMode) {
            'cookiebot' => ['type' => 'text/plain', 'data-cookieconsent' => 'statistics'],
            'usercentrics' => ['type' => 'text/plain', 'data-usercentrics' => $settings->consentService],
            'custom' => ['type' => 'text/plain'],
            'manual' => ['data-consent' => 'manual'],
            default => [],
        };

        $custom = [];
        if ($settings->consentMode === 'custom') {
            $custom = array_diff_key(array_change_key_case($settings->consentAttributes, CASE_LOWER), array_flip(self::RESERVED));
        }

        // Internal attributes first: on duplicate keys the left side wins, and
        // custom keys are lowercased and filtered, so nothing configurable can override them.
        return [
            'defer' => 'defer',
            'id' => 'dm-analytics',
            'data-endpoint' => $endpoint,
            'data-page-id' => (string)$pageId,
            'data-language-id' => (string)$languageId,
            'data-modules' => implode(',', $settings->modules),
        ] + $consent + $custom;
    }
}
