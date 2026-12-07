<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\ContentContext;

use Datamints\Analytics\ContentContext\NewsContentContextResolver;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class NewsContentContextResolverTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'dashboard',
        'scheduler',
    ];

    protected array $testExtensionsToLoad = [
        'typo3conf/ext/news',
        'typo3conf/ext/datamints_analytics',
    ];

    #[Test]
    public function supportsOnlyNewsPluginNamespace(): void
    {
        $subject = new NewsContentContextResolver();

        self::assertTrue($subject->supports('tx_news_pi1'));
        self::assertFalse($subject->supports('tx_somethingelse_pi1'));
    }

    #[Test]
    public function resolveLabelReturnsNewsTitle(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tx_news_domain_model_news.csv');

        $subject = new NewsContentContextResolver();

        self::assertSame('News: Beispiel-Veranstaltung 2026', $subject->resolveLabel('tx_news_pi1', 'news:42'));
    }

    #[Test]
    public function resolveLabelReturnsNullForUnknownNews(): void
    {
        $subject = new NewsContentContextResolver();

        self::assertNull($subject->resolveLabel('tx_news_pi1', 'news:999999'));
    }
}
