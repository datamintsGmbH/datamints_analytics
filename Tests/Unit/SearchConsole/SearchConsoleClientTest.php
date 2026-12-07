<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\SearchConsole;

use Datamints\Analytics\SearchConsole\SearchConsoleClient;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Http\RequestFactory;

class SearchConsoleClientTest extends TestCase
{
    private string $keyFile;

    protected function setUp(): void
    {
        parent::setUp();
        $keyPair = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($keyPair, $privateKeyPem);
        $this->keyFile = (string)tempnam(sys_get_temp_dir(), 'gsc-test-key-');
        file_put_contents($this->keyFile, json_encode([
            'client_email' => 'test@example.iam.gserviceaccount.com',
            'private_key' => $privateKeyPem,
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ]));
    }

    protected function tearDown(): void
    {
        if (is_file($this->keyFile)) {
            unlink($this->keyFile);
        }
        parent::tearDown();
    }

    #[Test]
    public function queryExchangesJwtForTokenThenCallsSearchAnalytics(): void
    {
        $requestFactory = $this->createMock(RequestFactory::class);
        $tokenResponse = new Response(200, [], Utils::streamFor(json_encode(['access_token' => 'fake-token'])));
        $dataResponse = new Response(200, [], Utils::streamFor(json_encode(['rows' => [
            ['keys' => ['/foo'], 'clicks' => 3.0, 'impressions' => 10.0, 'position' => 4.5],
        ]])));
        $requestFactory->expects(self::exactly(2))->method('request')
            ->willReturnOnConsecutiveCalls($tokenResponse, $dataResponse);

        $client = new SearchConsoleClient($requestFactory, $this->keyFile);
        $rows = $client->query('sc-domain:example.de', '2026-11-01', '2026-11-02', ['date', 'page']);

        self::assertSame([['keys' => ['/foo'], 'clicks' => 3.0, 'impressions' => 10.0, 'position' => 4.5]], $rows);
    }

    #[Test]
    public function queryBuildsAValidRs256Jwt(): void
    {
        $requestFactory = $this->createMock(RequestFactory::class);
        $capturedBody = null;
        $tokenResponse = new Response(200, [], Utils::streamFor(json_encode(['access_token' => 'x'])));
        $dataResponse = new Response(200, [], Utils::streamFor(json_encode(['rows' => []])));

        // query() legitimately makes two HTTP calls (token exchange, then the
        // data query itself) - only the first (the JWT assertion) matters here.
        $requestFactory->expects(self::exactly(2))->method('request')
            ->willReturnCallback(function (string $uri, string $method, array $options = []) use (&$capturedBody, $tokenResponse, $dataResponse) {
                if ($capturedBody === null) {
                    $capturedBody = $options['form_params']['assertion'] ?? null;
                    return $tokenResponse;
                }
                return $dataResponse;
            });

        $client = new SearchConsoleClient($requestFactory, $this->keyFile);
        $client->query('sc-domain:example.de', '2026-11-01', '2026-11-02', ['date']);

        [$headerB64, $claimsB64, $signatureB64] = explode('.', $capturedBody);
        $header = json_decode(base64_decode(strtr($headerB64, '-_', '+/')), true);
        $claims = json_decode(base64_decode(strtr($claimsB64, '-_', '+/')), true);
        self::assertSame(['alg' => 'RS256', 'typ' => 'JWT'], $header);
        self::assertSame('test@example.iam.gserviceaccount.com', $claims['iss']);
        self::assertSame('https://www.googleapis.com/auth/webmasters.readonly', $claims['scope']);
    }
}
