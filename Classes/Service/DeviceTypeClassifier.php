<?php

declare(strict_types=1);

namespace Datamints\Analytics\Service;

class DeviceTypeClassifier
{
    public function classify(string $userAgent): string
    {
        if (preg_match('/iPad|Tablet|(Android(?!.*Mobile))/i', $userAgent) === 1) {
            return 'tablet';
        }

        if (preg_match('/Mobi|iPhone|Android.*Mobile/i', $userAgent) === 1) {
            return 'mobile';
        }

        return 'desktop';
    }
}
