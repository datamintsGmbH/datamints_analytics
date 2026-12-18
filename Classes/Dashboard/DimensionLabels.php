<?php

declare(strict_types=1);

namespace Datamints\Analytics\Dashboard;

/**
 * Human-readable labels for the raw dimension keys stored in the summary
 * tables (device_type, browser, referrer type, traffic type).
 *
 * The key order of each map is also the color order of the entities in the
 * charts (color follows the entity, not its rank).
 */
final class DimensionLabels
{
    public const DEVICE = [
        'desktop' => 'Desktop',
        'mobile' => 'Mobil',
        'tablet' => 'Tablet',
    ];

    public const REFERRER = [
        'direct' => 'Direkt',
        'search' => 'Suchmaschine',
        'social' => 'Social Media',
        'external' => 'Andere Website',
        'ai' => 'KI-Assistent',
        'internal' => 'Interne Seite',
    ];

    public const TRAFFIC = [
        'human' => 'Mensch',
        'bot' => 'Bot',
    ];

    public const VISITOR_TYPE = [
        'Neu' => 'Neu',
        'Wiederkehrend' => 'Wiederkehrend',
    ];

    public const BROWSER = [
        'chrome' => 'Chrome',
        'safari' => 'Safari',
        'edge' => 'Edge',
        'firefox' => 'Firefox',
        'samsung' => 'Samsung Internet',
        'opera' => 'Opera',
        'facebook' => 'Facebook (In-App)',
        'instagram' => 'Instagram (In-App)',
        'tiktok' => 'TikTok (In-App)',
        'snapchat' => 'Snapchat (In-App)',
        'other' => 'Sonstige',
    ];

    /** Keys that never get a series hue. */
    public const NEUTRAL_KEYS = ['other', 'bot'];

    /**
     * Keeps the $max - 1 biggest entries and folds the rest into "other", so a
     * chart never needs more hues than the palette has.
     *
     * @param array<string,int> $breakdown
     * @return array<string,int>
     */
    public static function foldSmallest(array $breakdown, int $max): array
    {
        if (count($breakdown) <= $max) {
            return $breakdown;
        }
        $rest = $breakdown['other'] ?? 0;
        unset($breakdown['other']);
        arsort($breakdown);
        $kept = array_slice($breakdown, 0, $max - 1, true);
        $kept['other'] = $rest + array_sum(array_slice($breakdown, $max - 1, null, true));

        return $kept;
    }

    /**
     * @param array<string,int> $breakdown raw key => value
     * @param array<string,string> $labels
     * @return array{labels: list<string>, keys: list<string>, data: list<int>}
     */
    public static function apply(array $breakdown, array $labels): array
    {
        $keys = array_map('strval', array_keys($breakdown));

        return [
            'labels' => array_map(static fn (string $key): string => $labels[$key] ?? $key, $keys),
            'keys' => $keys,
            'data' => array_values($breakdown),
        ];
    }
}
