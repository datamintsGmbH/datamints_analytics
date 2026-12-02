<?php

declare(strict_types=1);

namespace Datamints\Analytics\Configuration;

use Datamints\Analytics\Service\VisitorHashService;

class VisitorHashServiceFactory
{
    public static function create(): VisitorHashService
    {
        return new VisitorHashService((string)$GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey']);
    }
}
