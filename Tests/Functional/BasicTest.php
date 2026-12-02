<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional;

use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class BasicTest extends FunctionalTestCase
{
    protected $testExtensionsToLoad = [
        'typo3conf/ext/datamints_analytics',
    ];

    /**
     * @test
     */
    public function extensionLoadsWithoutError(): void
    {
        self::assertTrue(true);
    }
}
