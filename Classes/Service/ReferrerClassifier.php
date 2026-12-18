<?php

declare(strict_types=1);

namespace Datamints\Analytics\Service;

class ReferrerClassifier
{
    private const SEARCH_ENGINES = ['google.', 'bing.', 'duckduckgo.', 'yahoo.', 'ecosia.', 'startpage.'];
    private const SOCIAL_NETWORKS = ['facebook.', 't.co', 'twitter.', 'x.com', 'linkedin.', 'instagram.', 'pinterest.'];

    public const AI_ASSISTANTS = [
        'chatgpt.com',
        'chat.openai.com',
        'perplexity.ai',
        'copilot.microsoft.com',
        'gemini.google.com',
        'claude.ai',
        'you.com',
        'chat.mistral.ai',
        'deepseek.com',
        'meta.ai',
        'poe.com',
    ];

    /**
     * True if the host is an AI assistant host or a subdomain of one.
     */
    public static function isAiHost(string $host): bool
    {
        foreach (self::AI_ASSISTANTS as $assistant) {
            if ($host === $assistant || str_ends_with($host, '.' . $assistant)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{type: string, host: ?string}
     */
    public function classify(?string $referrerUrl, string $currentHost, ?string $utmSource = null): array
    {
        $host = null;
        if ($referrerUrl !== null && $referrerUrl !== '') {
            $parsed = parse_url($referrerUrl, PHP_URL_HOST);
            if (is_string($parsed) && $parsed !== '') {
                $host = $parsed;
            }
        }

        if ($host === null) {
            $source = strtolower(trim((string)$utmSource));
            if ($source !== '' && self::isAiHost($source)) {
                return ['type' => 'ai', 'host' => $source];
            }

            return ['type' => 'direct', 'host' => null];
        }

        $host = strtolower($host);

        if ($host === strtolower($currentHost)) {
            return ['type' => 'internal', 'host' => $host];
        }

        if (self::isAiHost($host)) {
            return ['type' => 'ai', 'host' => $host];
        }

        foreach (self::SEARCH_ENGINES as $needle) {
            if (str_contains($host, $needle)) {
                return ['type' => 'search', 'host' => $host];
            }
        }

        foreach (self::SOCIAL_NETWORKS as $needle) {
            // Needles ending in "." are prefixes (facebook.*); the others are whole hosts, matched on a dot boundary.
            $matches = str_ends_with($needle, '.')
                ? str_contains($host, $needle)
                : ($host === $needle || str_ends_with($host, '.' . $needle));
            if ($matches) {
                return ['type' => 'social', 'host' => $host];
            }
        }

        return ['type' => 'external', 'host' => $host];
    }
}
