<?php

declare(strict_types=1);

namespace Datamints\Analytics\Service;

class BrowserClassifier
{
    /**
     * In-app WebViews (opened from within Instagram/Facebook/TikTok/Snapchat)
     * are checked first because, especially on iOS, they frequently drop the
     * "Safari/" engine token entirely - without this, real mobile traffic
     * from these apps (very common for young target audiences) falls
     * through every engine check below and is misclassified as "other".
     */
    public function classify(string $userAgent): string
    {
        if (preg_match('/Instagram/i', $userAgent) === 1) {
            return 'instagram';
        }
        if (preg_match('/FBAN|FBAV/i', $userAgent) === 1) {
            return 'facebook';
        }
        if (preg_match('/BytedanceWebview|TikTok|musical_ly/i', $userAgent) === 1) {
            return 'tiktok';
        }
        if (preg_match('/Snapchat/i', $userAgent) === 1) {
            return 'snapchat';
        }
        if (preg_match('/Edg(?:A|iOS)?\//i', $userAgent) === 1) {
            return 'edge';
        }
        if (preg_match('/SamsungBrowser\//i', $userAgent) === 1) {
            return 'samsung';
        }
        if (preg_match('/OPR\/|OPT\/|Opera/i', $userAgent) === 1) {
            return 'opera';
        }
        if (preg_match('/Firefox\/|FxiOS\//i', $userAgent) === 1) {
            return 'firefox';
        }
        if (preg_match('/Chrome\/|CriOS\//i', $userAgent) === 1) {
            return 'chrome';
        }
        if (preg_match('/Safari\//i', $userAgent) === 1) {
            return 'safari';
        }

        return 'other';
    }
}
