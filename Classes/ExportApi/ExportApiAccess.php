<?php

declare(strict_types=1);

namespace Datamints\Analytics\ExportApi;

use Psr\Clock\ClockInterface;
use TYPO3\CMS\Core\Clock\SystemClock;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Registry;

/**
 * Access management of the export API. The API is off by default; enabling it
 * generates a token of which only the SHA-256 hash is persisted (TYPO3 Registry).
 * The clear text token is returned exactly once by enable()/rotate().
 */
final class ExportApiAccess
{
    private const NAMESPACE = 'datamints_analytics';

    private readonly ClockInterface $clock;

    public function __construct(
        private readonly Registry $registry,
        private readonly ConnectionPool $connectionPool,
        ?ClockInterface $clock = null,
    ) {
        $this->clock = $clock ?? new SystemClock();
    }

    public function get(string $site): ?ApiAccessState
    {
        return $this->read($site)['state'] ?? null;
    }

    /**
     * Enables the API (or rotates the token if already enabled) and returns the clear text token.
     */
    public function enable(string $site, string $user): string
    {
        return $this->rotate($site, $user);
    }

    /**
     * Generates a new token, invalidating the old one. Keeps the IP allow list.
     */
    public function rotate(string $site, string $user): string
    {
        $token = bin2hex(random_bytes(32));
        $existing = $this->get($site);
        $this->store($site, new ApiAccessState(
            hash('sha256', $token),
            $this->clock->now()->getTimestamp(),
            $user,
            null,
            null,
            $existing?->allowedIps ?? '',
        ));

        return $token;
    }

    public function disable(string $site): void
    {
        $this->registry->remove(self::NAMESPACE, $this->key($site));
    }

    public function setAllowedIps(string $site, string $list): void
    {
        $read = $this->read($site) ?? throw new \RuntimeException('Export API is not enabled for site "' . $site . '".', 1766000001);
        $state = $read['state'];

        $entries = array_values(array_filter(
            array_map('trim', explode(',', $list)),
            static fn(string $entry): bool => $entry !== ''
        ));
        foreach ($entries as $entry) {
            if (!$this->isValidIpOrCidr($entry)) {
                throw new \InvalidArgumentException('Invalid IP address or CIDR range: "' . $entry . '".', 1766000002);
            }
        }

        if (!$this->updateIfUnchanged($site, $read['raw'], new ApiAccessState(
            $state->tokenHash,
            $state->createdAt,
            $state->createdBy,
            $state->lastAccessAt,
            $state->lastAccessIp,
            implode(', ', $entries),
        ))) {
            throw new \RuntimeException('Export API access of site "' . $site . '" was changed or disabled concurrently.', 1766000004);
        }
    }

    public function verify(string $site, string $token): bool
    {
        $state = $this->get($site);
        if ($state === null) {
            return false;
        }

        return hash_equals($state->tokenHash, hash('sha256', $token));
    }

    /**
     * Records a successful access. Never creates or resurrects an entry: if the access was
     * disabled or the token rotated since the request verified $token, this is a silent no-op.
     */
    public function recordAccess(string $site, string $token, string $ip): void
    {
        $read = $this->read($site);
        if ($read === null || !hash_equals($read['state']->tokenHash, hash('sha256', $token))) {
            return;
        }
        $state = $read['state'];
        $this->updateIfUnchanged($site, $read['raw'], new ApiAccessState(
            $state->tokenHash,
            $state->createdAt,
            $state->createdBy,
            $this->clock->now()->getTimestamp(),
            $ip,
            $state->allowedIps,
        ));
    }

    /**
     * Fresh read from sys_registry (the Registry singleton caches a whole namespace per request
     * and would return stale state after a disable/rotate by another process).
     *
     * @return array{raw: string, state: ApiAccessState}|null
     */
    private function read(string $site): ?array
    {
        $raw = $this->connectionPool->getConnectionForTable('sys_registry')->createQueryBuilder()
            ->select('entry_value')
            ->from('sys_registry')
            ->where(
                'entry_namespace = :ns',
                'entry_key = :key'
            )
            ->setParameter('ns', self::NAMESPACE)
            ->setParameter('key', $this->key($site))
            ->executeQuery()
            ->fetchOne();
        if (!is_string($raw)) {
            return null;
        }
        $data = @unserialize($raw, ['allowed_classes' => false]);
        if (!is_array($data)
            || !isset($data['tokenHash'], $data['createdAt'])
            || !is_string($data['tokenHash']) || $data['tokenHash'] === ''
            || !is_int($data['createdAt'])
        ) {
            return null;
        }

        return [
            'raw' => $raw,
            'state' => new ApiAccessState(
                $data['tokenHash'],
                $data['createdAt'],
                is_string($data['createdBy'] ?? null) ? $data['createdBy'] : '',
                is_int($data['lastAccessAt'] ?? null) ? $data['lastAccessAt'] : null,
                is_string($data['lastAccessIp'] ?? null) ? $data['lastAccessIp'] : null,
                is_string($data['allowedIps'] ?? null) ? $data['allowedIps'] : '',
            ),
        ];
    }

    /**
     * Compare-and-swap UPDATE: only touches the row if it still holds $expectedRaw. Never inserts.
     */
    private function updateIfUnchanged(string $site, string $expectedRaw, ApiAccessState $state): bool
    {
        $affected = $this->connectionPool->getConnectionForTable('sys_registry')->update(
            'sys_registry',
            ['entry_value' => serialize($this->toArray($state))],
            [
                'entry_namespace' => self::NAMESPACE,
                'entry_key' => $this->key($site),
                'entry_value' => $expectedRaw,
            ],
            ['entry_value' => Connection::PARAM_LOB, 'entry_namespace' => Connection::PARAM_STR, 'entry_key' => Connection::PARAM_STR]
        );

        return $affected > 0;
    }

    private function store(string $site, ApiAccessState $state): void
    {
        $this->registry->set(self::NAMESPACE, $this->key($site), $this->toArray($state));
    }

    /** @return array<string, mixed> */
    private function toArray(ApiAccessState $state): array
    {
        return [
            'tokenHash' => $state->tokenHash,
            'createdAt' => $state->createdAt,
            'createdBy' => $state->createdBy,
            'lastAccessAt' => $state->lastAccessAt,
            'lastAccessIp' => $state->lastAccessIp,
            'allowedIps' => $state->allowedIps,
        ];
    }

    private function key(string $site): string
    {
        return 'api:' . $site;
    }

    private function isValidIpOrCidr(string $entry): bool
    {
        if (filter_var($entry, FILTER_VALIDATE_IP) !== false) {
            return true;
        }
        if (!str_contains($entry, '/')) {
            return false;
        }
        [$ip, $prefix] = explode('/', $entry, 2);
        if (!ctype_digit($prefix)) {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            return (int)$prefix <= 32;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            return (int)$prefix <= 128;
        }

        return false;
    }
}
