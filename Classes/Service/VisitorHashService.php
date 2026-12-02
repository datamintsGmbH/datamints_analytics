<?php

declare(strict_types=1);

namespace Datamints\Analytics\Service;

class VisitorHashService
{
    private string $encryptionKey;

    public function __construct(string $encryptionKey)
    {
        $this->encryptionKey = $encryptionKey;
    }

    public function hash(string $ip, string $userAgent, string $siteIdentifier, \DateTimeImmutable $now): string
    {
        $dailySalt = hash_hmac('sha256', $now->format('Y-m-d'), $this->encryptionKey);

        return hash('sha256', $ip . $userAgent . $siteIdentifier . $dailySalt);
    }

    public function stableHash(string $ip, string $userAgent, string $siteIdentifier): string
    {
        return hash_hmac('sha256', $ip . $userAgent . $siteIdentifier, $this->encryptionKey);
    }
}
