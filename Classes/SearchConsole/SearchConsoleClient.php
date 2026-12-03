<?php

declare(strict_types=1);

namespace Datamints\Analytics\SearchConsole;

use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Authenticates against Google as a service account (hand-rolled RS256 JWT,
 * no OAuth client library) and queries the Search Analytics API.
 *
 * No composer dependency beyond what TYPO3 core already ships (Guzzle via
 * RequestFactory, ext-openssl) is used on purpose - see the Search Console
 * design spec for why.
 */
class SearchConsoleClient implements SearchConsoleClientInterface
{
    private const SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';
    private const SEARCH_ANALYTICS_ENDPOINT = 'https://www.googleapis.com/webmasters/v3/sites/%s/searchAnalytics/query';

    public function __construct(
        private readonly RequestFactory $requestFactory,
        private readonly string $serviceAccountKeyFile
    ) {
    }

    public function query(
        string $siteUrl,
        string $startDate,
        string $endDate,
        array $dimensions,
        int $rowLimit = 25000,
        int $startRow = 0
    ): array {
        $key = $this->loadServiceAccountKey();
        $jwt = $this->buildSignedJwt($key);
        $accessToken = $this->fetchAccessToken($jwt, $key['token_uri']);

        $endpoint = sprintf(self::SEARCH_ANALYTICS_ENDPOINT, rawurlencode($siteUrl));
        $response = $this->requestFactory->request($endpoint, 'POST', [
            'headers' => [
                'Authorization' => 'Bearer ' . $accessToken,
            ],
            'json' => [
                'startDate' => $startDate,
                'endDate' => $endDate,
                'dimensions' => $dimensions,
                'rowLimit' => $rowLimit,
                'startRow' => $startRow,
            ],
        ]);

        $decoded = json_decode((string)$response->getBody(), true);

        return array_map(
            static fn (array $row): array => [
                'keys' => array_map('strval', $row['keys'] ?? []),
                'clicks' => (float)($row['clicks'] ?? 0),
                'impressions' => (float)($row['impressions'] ?? 0),
                'position' => (float)($row['position'] ?? 0),
            ],
            $decoded['rows'] ?? []
        );
    }

    /**
     * @return array{client_email: string, private_key: string, token_uri: string}
     */
    private function loadServiceAccountKey(): array
    {
        if (!is_readable($this->serviceAccountKeyFile)) {
            throw new \RuntimeException(
                sprintf('Search Console service account key file "%s" is not readable.', $this->serviceAccountKeyFile),
                1764662401
            );
        }

        $key = json_decode((string)file_get_contents($this->serviceAccountKeyFile), true);
        if (!is_array($key) || !isset($key['client_email'], $key['private_key'], $key['token_uri'])) {
            throw new \RuntimeException(
                sprintf('Search Console service account key file "%s" is missing required fields (client_email, private_key, token_uri).', $this->serviceAccountKeyFile),
                1764662402
            );
        }

        return $key;
    }

    /**
     * @param array{client_email: string, private_key: string, token_uri: string} $key
     */
    private function buildSignedJwt(array $key): string
    {
        $issuedAt = time();
        $header = ['alg' => 'RS256', 'typ' => 'JWT'];
        $claims = [
            'iss' => $key['client_email'],
            'scope' => self::SCOPE,
            'aud' => $key['token_uri'],
            'iat' => $issuedAt,
            'exp' => $issuedAt + 3600,
        ];

        $signingInput = $this->base64UrlEncode((string)json_encode($header)) . '.' . $this->base64UrlEncode((string)json_encode($claims));

        $signed = openssl_sign($signingInput, $signature, $key['private_key'], OPENSSL_ALGO_SHA256);
        if (!$signed) {
            throw new \RuntimeException('Failed to sign Search Console JWT assertion - check the service account private key.', 1764662403);
        }

        return $signingInput . '.' . $this->base64UrlEncode($signature);
    }

    private function fetchAccessToken(string $jwt, string $tokenUri): string
    {
        $response = $this->requestFactory->request($tokenUri, 'POST', [
            'form_params' => [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ],
        ]);

        $decoded = json_decode((string)$response->getBody(), true);
        if (!is_array($decoded) || !isset($decoded['access_token'])) {
            throw new \RuntimeException('Google token endpoint did not return an access_token.', 1764662404);
        }

        return (string)$decoded['access_token'];
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
