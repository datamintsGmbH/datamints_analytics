<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\Middleware;

use Datamints\Analytics\Middleware\TrackingMiddleware;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class TrackingMiddlewareTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'dashboard',
        'scheduler',
    ];

    protected array $testExtensionsToLoad = [
        'typo3conf/ext/datamints_analytics',
    ];

    private function buildRequest(bool $enabled, string $userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)'): ServerRequestInterface
    {
        $site = new Site('main', 1, [
            'base' => '/',
            'analytics' => ['enabled' => $enabled],
        ]);
        $pageArguments = new PageArguments(8, '0', []);

        $request = new ServerRequest('https://www.example.com/news/example', 'GET', 'php://input', [], [
            'REMOTE_ADDR' => '203.0.113.5',
        ]);

        return $request
            ->withAttribute('site', $site)
            ->withAttribute('routing', $pageArguments)
            ->withHeader('User-Agent', $userAgent);
    }

    private function buildHandler(): RequestHandlerInterface
    {
        return new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response();
            }
        };
    }

    #[Test]
    public function tracksPageviewWhenEnabled(): void
    {
        $subject = GeneralUtility::makeInstance(TrackingMiddleware::class);

        $subject->process($this->buildRequest(true), $this->buildHandler());

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_event');
        $count = $connection->count('*', 'tx_analytics_event', []);

        self::assertSame(1, $count);
    }

    #[Test]
    public function doesNotTrackWhenDisabledForSite(): void
    {
        $subject = GeneralUtility::makeInstance(TrackingMiddleware::class);

        $subject->process($this->buildRequest(false), $this->buildHandler());

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_event');
        self::assertSame(0, $connection->count('*', 'tx_analytics_event', []));
    }

    #[Test]
    public function tracksKnownBotsWithIsBotFlagSet(): void
    {
        $subject = GeneralUtility::makeInstance(TrackingMiddleware::class);

        $subject->process(
            $this->buildRequest(true, 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'),
            $this->buildHandler()
        );

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_event');
        self::assertSame(1, $connection->count('*', 'tx_analytics_event', []));
        self::assertSame(1, (int)$connection->select(['is_bot'], 'tx_analytics_event')->fetchOne());
    }

    #[Test]
    public function tracksRegularVisitorsWithIsBotFlagUnset(): void
    {
        $subject = GeneralUtility::makeInstance(TrackingMiddleware::class);

        $subject->process($this->buildRequest(true), $this->buildHandler());

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_event');
        self::assertSame(0, (int)$connection->select(['is_bot'], 'tx_analytics_event')->fetchOne());
    }

    #[Test]
    public function doesNotTrackShortcutPages(): void
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $connection->insert('pages', [
            'uid' => 8,
            'pid' => 0,
            'doktype' => 4,
            'title' => 'Old Shortcut',
        ]);

        $subject = GeneralUtility::makeInstance(TrackingMiddleware::class);
        $subject->process($this->buildRequest(true), $this->buildHandler());

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_event');
        self::assertSame(0, $connection->count('*', 'tx_analytics_event', []));
    }

    #[Test]
    public function alwaysCallsTheHandlerEvenIfTrackingIsSkipped(): void
    {
        $subject = GeneralUtility::makeInstance(TrackingMiddleware::class);

        $response = $subject->process($this->buildRequest(false), $this->buildHandler());

        self::assertSame(200, $response->getStatusCode());
    }

    #[Test]
    public function doesNotTrackWhenBackendUserIsLoggedIn(): void
    {
        $backendUser = new \TYPO3\CMS\Core\Authentication\BackendUserAuthentication();
        $backendUser->user = ['uid' => 1, 'username' => 'admin'];
        $GLOBALS['BE_USER'] = $backendUser;

        try {
            $subject = GeneralUtility::makeInstance(TrackingMiddleware::class);
            $subject->process($this->buildRequest(true), $this->buildHandler());
        } finally {
            unset($GLOBALS['BE_USER']);
        }

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_event');
        self::assertSame(0, $connection->count('*', 'tx_analytics_event', []));
    }

    #[Test]
    public function trackingFailureNeverBreaksTheResponse(): void
    {
        $throwingEventRepository = new class extends \Datamints\Analytics\Domain\Repository\EventRepository {
            public function insertEvent(array $event): void
            {
                throw new \RuntimeException('simulated DB failure');
            }
        };

        $subject = new TrackingMiddleware(
            new \Datamints\Analytics\Service\VisitorHashService('test-key'),
            new \Datamints\Analytics\Service\BotDetectionService(
                __DIR__ . '/../../../Resources/Private/Data/crawler-user-agents.json'
            ),
            new \Datamints\Analytics\Service\DeviceTypeClassifier(),
            new \Datamints\Analytics\Service\BrowserClassifier(),
            new \Datamints\Analytics\Service\ReferrerClassifier(),
            new \Datamints\Analytics\ContentContext\ContentContextResolverRegistry([]),
            $throwingEventRepository,
            new \Datamints\Analytics\Domain\Repository\PageRepository()
        );

        $response = $subject->process($this->buildRequest(true), $this->buildHandler());

        self::assertSame(200, $response->getStatusCode());
    }

    #[Test]
    public function tracksBrowserFromUserAgent(): void
    {
        $subject = GeneralUtility::makeInstance(TrackingMiddleware::class);

        $subject->process(
            $this->buildRequest(true, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:120.0) Gecko/20100101 Firefox/120.0'),
            $this->buildHandler()
        );

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_event');
        $row = $connection->select(['browser'], 'tx_analytics_event')->fetchAssociative();

        self::assertSame('firefox', $row['browser']);
    }

    #[Test]
    public function tracksAiReferrerFromUtmSourceWithoutReferer(): void
    {
        $subject = GeneralUtility::makeInstance(TrackingMiddleware::class);

        $subject->process(
            $this->buildRequest(true)->withQueryParams(['utm_source' => 'chatgpt.com']),
            $this->buildHandler()
        );

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_event');
        $row = $connection->select(['referrer_type', 'referrer_host', 'url_path'], 'tx_analytics_event')->fetchAssociative();

        self::assertSame('ai', $row['referrer_type']);
        self::assertSame('chatgpt.com', $row['referrer_host']);
        self::assertSame('/news/example', $row['url_path']);
    }

    #[Test]
    public function tracksAStableVisitorHashThatDoesNotChangeBetweenRequests(): void
    {
        $subject = GeneralUtility::makeInstance(TrackingMiddleware::class);
        $encryptionKey = (string)$GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'];
        $visitorHashService = new \Datamints\Analytics\Service\VisitorHashService($encryptionKey);

        $subject->process($this->buildRequest(true), $this->buildHandler());

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_event');
        $row = $connection->select(['stable_visitor_hash'], 'tx_analytics_event')->fetchAssociative();

        $expected = $visitorHashService->stableHash('203.0.113.5', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)', 'main');
        self::assertSame($expected, $row['stable_visitor_hash']);
    }
}
