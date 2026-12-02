<?php

declare(strict_types=1);

namespace Datamints\Analytics\Service;

class BotDetectionService
{
    /** @var string[] */
    private array $patterns;

    public function __construct(string $patternFile)
    {
        $data = json_decode((string)file_get_contents($patternFile), true, 512, JSON_THROW_ON_ERROR);
        $this->patterns = array_column($data, 'pattern');
    }

    public function isBot(string $userAgent): bool
    {
        if ($userAgent === '') {
            return true;
        }

        foreach ($this->patterns as $pattern) {
            if (stripos($userAgent, $pattern) !== false) {
                return true;
            }
        }

        return false;
    }
}
