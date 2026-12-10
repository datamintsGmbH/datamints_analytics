<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\Service;

use Datamints\Analytics\Service\SiteLabelResolver;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

class SiteLabelResolverTest extends TestCase
{
    #[Test]
    public function labelsPagesWithTheSiteTitleWhenTheyComeFromSeveralSites(): void
    {
        $rows = $this->createSubject()->labelPagesIfMixed([['page_id' => 10], ['page_id' => 20], ['page_id' => 11]]);

        self::assertSame(['Lumen Home', 'Lumen Pro', 'Lumen Home'], array_column($rows, 'site'));
    }

    #[Test]
    public function leavesTheLabelEmptyWhenAllPagesBelongToOneSite(): void
    {
        $rows = $this->createSubject()->labelPagesIfMixed([['page_id' => 10], ['page_id' => 11], ['page_id' => 99]]);

        // Page 99 has no site (deleted page) - that alone does not make the list mixed.
        self::assertSame(['', '', ''], array_column($rows, 'site'));
    }

    #[Test]
    public function usesTheIdentifierWhenTheSiteHasNoTitle(): void
    {
        $subject = $this->createSubject();

        self::assertSame('Lumen Pro', $subject->getLabel('pro'));
        self::assertSame('untitled', $subject->getLabel('untitled'));
        self::assertSame('unknown', $subject->getLabel('unknown'));
    }

    #[Test]
    public function supportsACustomPageIdKey(): void
    {
        $rows = $this->createSubject()->labelPagesIfMixed([['pageId' => 10], ['pageId' => 20]], 'pageId');

        self::assertSame(['Lumen Home', 'Lumen Pro'], array_column($rows, 'site'));
    }

    private function createSubject(): SiteLabelResolver
    {
        $sites = [
            'main' => new Site('main', 1, ['base' => 'https://main.example/', 'languages' => [['languageId' => 0, 'title' => 'Deutsch', 'locale' => 'de_DE', 'base' => '/', 'websiteTitle' => 'Lumen Home']]]),
            'pro' => new Site('pro', 2, ['base' => 'https://pro.example/', 'websiteTitle' => 'Lumen Pro', 'languages' => [['languageId' => 0, 'title' => 'Deutsch', 'locale' => 'de_DE', 'base' => '/']]]),
            'at' => new Site('at', 4, ['base' => 'https://at.example/', 'websiteTitle' => 'Lumen Home', 'languages' => [['languageId' => 0, 'title' => 'Deutsch', 'locale' => 'de_AT', 'base' => '/']]]),
            'untitled' => new Site('untitled', 3, ['base' => 'https://untitled.example/', 'languages' => [['languageId' => 0, 'title' => 'Deutsch', 'locale' => 'de_DE', 'base' => '/']]]),
        ];
        $siteFinder = $this->createStub(SiteFinder::class);
        $siteFinder->method('getSiteByPageId')->willReturnCallback(static function (int $pageId) use ($sites): Site {
            return match (true) {
                $pageId >= 10 && $pageId < 20 => $sites['main'],
                $pageId >= 20 && $pageId < 30 => $sites['pro'],
                $pageId >= 40 && $pageId < 50 => $sites['at'],
                default => throw new SiteNotFoundException('none', 1),
            };
        });
        $siteFinder->method('getSiteByIdentifier')->willReturnCallback(static function (string $identifier) use ($sites): Site {
            return $sites[$identifier] ?? throw new SiteNotFoundException('none', 1);
        });

        return new SiteLabelResolver($siteFinder);
    }

    #[Test]
    public function sitesWithTheSameTitleAreToldApartByTheirIdentifier(): void
    {
        $rows = $this->createSubject()->labelPagesIfMixed([['page_id' => 10], ['page_id' => 40]]);

        self::assertSame(['Lumen Home (main)', 'Lumen Home (at)'], array_column($rows, 'site'));
    }

    #[Test]
    public function getLabelsAddsTheIdentifierOnlyToCollidingTitles(): void
    {
        self::assertSame(
            ['main' => 'Lumen Home (main)', 'pro' => 'Lumen Pro', 'at' => 'Lumen Home (at)'],
            $this->createSubject()->getLabels(['main', 'pro', 'at'])
        );
    }
}
