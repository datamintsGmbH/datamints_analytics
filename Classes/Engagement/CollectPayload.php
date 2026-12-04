<?php

declare(strict_types=1);

namespace Datamints\Analytics\Engagement;

/**
 * Validated beacon body of the collect endpoint.
 */
final class CollectPayload
{
    private const MAX_BODY_BYTES = 4096;
    private const MAX_MS = 14400000;
    private const MAX_EVENTS = 20;
    private const SLUG_PATTERN = '/^[a-z0-9-]{1,40}$/';

    /**
     * @param list<array{0: string, 1: string}> $events
     */
    private function __construct(
        public readonly int $pageId,
        public readonly int $languageId,
        public readonly int $engagedMs,
        public readonly int $maxScroll,
        public readonly int $sinceLoadMs,
        public readonly array $events,
    ) {
    }

    public static function fromJson(string $body): ?self
    {
        if (strlen($body) > self::MAX_BODY_BYTES) {
            return null;
        }
        try {
            $data = json_decode($body, true, 4, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        if (!is_array($data)) {
            return null;
        }

        $pageId = self::toInt($data['p'] ?? null);
        if ($pageId === null || $pageId <= 0 || !self::isNumber($data['p'])) {
            return null;
        }
        $sinceLoad = self::toInt($data['d'] ?? null);
        if ($sinceLoad === null) {
            return null;
        }

        return new self(
            $pageId,
            max(0, self::toInt($data['l'] ?? null) ?? 0),
            self::clamp(self::toInt($data['t'] ?? null) ?? 0, self::MAX_MS),
            self::clamp(self::toInt($data['s'] ?? null) ?? 0, 100),
            self::clamp($sinceLoad, self::MAX_MS),
            self::parseEvents($data['e'] ?? null),
        );
    }

    private static function isNumber(mixed $value): bool
    {
        return is_int($value) || is_float($value) || (is_string($value) && is_numeric($value));
    }

    private static function toInt(mixed $value): ?int
    {
        if (!self::isNumber($value)) {
            return null;
        }
        $number = (float)$value;
        if (!is_finite($number)) {
            return null;
        }
        return (int)max(-1.0e15, min(1.0e15, $number));
    }

    private static function clamp(int $value, int $max): int
    {
        return max(0, min($max, $value));
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private static function parseEvents(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $events = [];
        foreach ($raw as $event) {
            if (!is_array($event) || count($event) !== 2 || !array_key_exists(0, $event) || !array_key_exists(1, $event)) {
                continue;
            }
            [$category, $action] = [$event[0], $event[1]];
            if (!is_string($category) || !is_string($action)
                || preg_match(self::SLUG_PATTERN, $category) !== 1
                || preg_match(self::SLUG_PATTERN, $action) !== 1) {
                continue;
            }
            $events[] = [$category, $action];
            if (count($events) >= self::MAX_EVENTS) {
                break;
            }
        }
        return $events;
    }
}
