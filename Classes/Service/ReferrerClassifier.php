<?php

declare(strict_types=1);

namespace Datamints\Analytics\Service;

class ReferrerClassifier
{
    private const SEARCH_ENGINES = ['google.', 'bing.', 'duckduckgo.', 'yahoo.', 'ecosia.', 'startpage.'];
    private const SOCIAL_NETWORKS = ['facebook.', 't.co', 'twitter.', 'x.com', 'linkedin.', 'instagram.', 'pinterest.'];

    /**
     * @return array{type: string, host: ?string}
     */
    public function classify(?string $referrerUrl, string $currentHost): array
    {
        if ($referrerUrl === null || $referrerUrl === '') {
            return ['type' => 'direct', 'host' => null];
        }

        $host = parse_url($referrerUrl, PHP_URL_HOST);
        if (!is_string($host) || $host === '') {
            return ['type' => 'direct', 'host' => null];
        }

        $host = strtolower($host);

        if ($host === strtolower($currentHost)) {
            return ['type' => 'internal', 'host' => $host];
        }

        foreach (self::SEARCH_ENGINES as $needle) {
            if (str_contains($host, $needle)) {
                return ['type' => 'search', 'host' => $host];
            }
        }

        foreach (self::SOCIAL_NETWORKS as $needle) {
            if (str_contains($host, $needle)) {
                return ['type' => 'social', 'host' => $host];
            }
        }

        return ['type' => 'external', 'host' => $host];
    }
}
