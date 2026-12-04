<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class BasicTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'dashboard',
        'scheduler',
    ];

    protected array $testExtensionsToLoad = [
        'typo3conf/ext/datamints_analytics',
    ];

    #[Test]
    public function extensionLoadsWithoutError(): void
    {
        self::assertTrue(true);
    }
}
