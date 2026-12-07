<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\Service;

use Datamints\Analytics\Service\BrowserClassifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class BrowserClassifierTest extends TestCase
{
    #[Test]
    #[DataProvider('userAgentProvider')]
    public function classifiesUserAgent(string $userAgent, string $expected): void
    {
        $subject = new BrowserClassifier();

        self::assertSame($expected, $subject->classify($userAgent));
    }

    public static function userAgentProvider(): array
    {
        return [
            'Edge (contains Chrome and Safari tokens)' => [
                'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/119.0.0.0 Safari/537.36 Edg/119.0.0.0',
                'edge',
            ],
            'Opera (contains Chrome and Safari tokens)' => [
                'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/119.0.0.0 Safari/537.36 OPR/105.0.0.0',
                'opera',
            ],
            'Chrome (contains Safari token)' => [
                'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/119.0.0.0 Safari/537.36',
                'chrome',
            ],
            'Firefox' => [
                'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:120.0) Gecko/20100101 Firefox/120.0',
                'firefox',
            ],
            'Real Safari (no Chrome token)' => [
                'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15',
                'safari',
            ],
            'Instagram in-app browser on iOS (no Safari token at all)' => [
                'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 Instagram 302.0.0.23.114 (iPhone13,2; iOS 17_4; en_US; en-US; scale=3.00; 1170x2532; 500302274) NW/3',
                'instagram',
            ],
            'Facebook in-app browser on Android (contains Chrome token, must still be detected as Facebook)' => [
                'Mozilla/5.0 (Linux; Android 12; SM-G991B Build/SP1A.210812.016; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/117.0.0.0 Mobile Safari/537.36 [FB_IAB/FB4A;FBAV/443.0.0.0.0;]',
                'facebook',
            ],
            'TikTok in-app browser on Android' => [
                'Mozilla/5.0 (Linux; Android 13; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/122.0.0.0 Mobile Safari/537.36 musical_ly_2024001010 BytedanceWebview/d8a21c6',
                'tiktok',
            ],
            'Snapchat in-app browser on iOS' => [
                'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 Snapchat/12.79.0.35',
                'snapchat',
            ],
            'Samsung Internet (contains Chrome token, must still be detected as Samsung Internet)' => [
                'Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/24.0 Chrome/115.0.0.0 Mobile Safari/537.36',
                'samsung',
            ],
            'Chrome on iOS (CriOS)' => [
                'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/124.0.6367.113 Mobile/15E148 Safari/604.1',
                'chrome',
            ],
            'Firefox on iOS (FxiOS)' => [
                'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) FxiOS/126.0 Mobile/15E148 Safari/605.1.15',
                'firefox',
            ],
            'Edge on Android (EdgA, contains Chrome token, must still be detected as Edge)' => [
                'Mozilla/5.0 (Linux; Android 10; ONEPLUS A6003) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.114 Mobile Safari/537.36 EdgA/46.3.4.5155',
                'edge',
            ],
            'Unknown UA' => [
                'SomeUnknownAgent/1.0',
                'other',
            ],
        ];
    }
}
