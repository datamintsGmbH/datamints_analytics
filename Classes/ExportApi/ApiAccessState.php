<?php

declare(strict_types=1);

namespace Datamints\Analytics\ExportApi;

/**
 * Persisted access state of the export API for one site. The token itself is
 * never part of it, only its SHA-256 hash.
 */
final readonly class ApiAccessState
{
    public function __construct(
        public string $tokenHash,
        public int $createdAt,
        public string $createdBy,
        public ?int $lastAccessAt,
        public ?string $lastAccessIp,
        /** Comma separated IPs / CIDR ranges; empty string = all IPs allowed. */
        public string $allowedIps,
    ) {}
}
