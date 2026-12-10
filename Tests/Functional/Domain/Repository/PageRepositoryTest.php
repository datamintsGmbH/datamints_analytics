<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\Domain\Repository;

use Datamints\Analytics\Domain\Repository\PageRepository;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class PageRepositoryTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'dashboard',
        'scheduler',
    ];

    protected array $testExtensionsToLoad = [
        'typo3conf/ext/datamints_analytics',
    ];

    #[Test]
    public function getDoktypeReturnsDoktypeOfExistingPage(): void
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $connection->insert('pages', [
            'uid' => 1,
            'pid' => 0,
            'doktype' => 1,
            'title' => 'Root',
        ]);

        $subject = new PageRepository();

        self::assertSame(1, $subject->getDoktype(1));
    }

    #[Test]
    public function getDoktypeReturnsZeroForUnknownPage(): void
    {
        $subject = new PageRepository();

        self::assertSame(0, $subject->getDoktype(999999));
    }

    #[Test]
    public function getTitleAndSlugReturnsRealValues(): void
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $connection->insert('pages', [
            'uid' => 8,
            'pid' => 0,
            'doktype' => 1,
            'title' => 'Startseite',
            'slug' => '/',
        ]);

        $subject = new PageRepository();

        self::assertSame(['title' => 'Startseite', 'slug' => '/'], $subject->getTitleAndSlug(8));
    }

    #[Test]
    public function getTitleAndSlugFallsBackForUnknownPage(): void
    {
        $subject = new PageRepository();

        self::assertSame(['title' => 'Gelöschte Seite (ID 999999)', 'slug' => ''], $subject->getTitleAndSlug(999999));
    }

    #[Test]
    public function getTitleAndSlugReturnsSessionEndLabelForPageIdZero(): void
    {
        $subject = new PageRepository();

        self::assertSame(['title' => 'Sitzung endet hier', 'slug' => ''], $subject->getTitleAndSlug(0));
    }

    #[Test]
    public function getChildPageIdsReturnsOnlyDirectVisibleContentChildren(): void
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $connection->insert('pages', ['uid' => 1, 'pid' => 0, 'doktype' => 1, 'title' => 'Root', 'sorting' => 0]);
        $connection->insert('pages', ['uid' => 2, 'pid' => 1, 'doktype' => 1, 'title' => 'Child A', 'sorting' => 10]);
        $connection->insert('pages', ['uid' => 3, 'pid' => 1, 'doktype' => 1, 'title' => 'Child B', 'sorting' => 20]);
        $connection->insert('pages', ['uid' => 4, 'pid' => 1, 'doktype' => 254, 'title' => 'Folder', 'sorting' => 30]);
        $connection->insert('pages', ['uid' => 5, 'pid' => 1, 'doktype' => 1, 'title' => 'Hidden', 'hidden' => 1, 'sorting' => 40]);
        $connection->insert('pages', ['uid' => 6, 'pid' => 1, 'doktype' => 1, 'title' => 'Deleted', 'deleted' => 1, 'sorting' => 50]);
        $connection->insert('pages', ['uid' => 7, 'pid' => 2, 'doktype' => 1, 'title' => 'Grandchild', 'sorting' => 10]);

        $subject = new PageRepository();

        self::assertSame([2, 3], $subject->getChildPageIds(1));
    }

    #[Test]
    public function getChildPageIdsReturnsEmptyArrayForPageWithoutChildren(): void
    {
        $subject = new PageRepository();

        self::assertSame([], $subject->getChildPageIds(999999));
    }

    #[Test]
    public function getAllContentPageIdsDescendsThroughFoldersButExcludesThemFromResult(): void
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        // Root (content page, included)
        $connection->insert('pages', ['uid' => 1, 'pid' => 0, 'doktype' => 1, 'title' => 'Root', 'sorting' => 0]);
        // Direct content child of root (included)
        $connection->insert('pages', ['uid' => 2, 'pid' => 1, 'doktype' => 1, 'title' => 'Direct Child', 'sorting' => 10]);
        // Sysfolder direct child of root (excluded from result, but descended into)
        $connection->insert('pages', ['uid' => 3, 'pid' => 1, 'doktype' => 254, 'title' => 'Folder', 'sorting' => 20]);
        // Real content page nested inside the folder (included)
        $connection->insert('pages', ['uid' => 4, 'pid' => 3, 'doktype' => 1, 'title' => 'Page In Folder', 'sorting' => 10]);
        // Grandchild nested under that page (included)
        $connection->insert('pages', ['uid' => 5, 'pid' => 4, 'doktype' => 1, 'title' => 'Grandchild', 'sorting' => 10]);
        // Hidden page nested inside the folder (excluded, and not descended into)
        $connection->insert('pages', ['uid' => 6, 'pid' => 3, 'doktype' => 1, 'title' => 'Hidden', 'hidden' => 1, 'sorting' => 20]);
        // Deleted page nested inside the folder (excluded, and not descended into)
        $connection->insert('pages', ['uid' => 7, 'pid' => 3, 'doktype' => 1, 'title' => 'Deleted', 'deleted' => 1, 'sorting' => 30]);
        // Child that would exist under the hidden page - proves we don't descend into hidden pages
        $connection->insert('pages', ['uid' => 8, 'pid' => 6, 'doktype' => 1, 'title' => 'Child Of Hidden', 'sorting' => 10]);

        $subject = new PageRepository();

        $result = $subject->getAllContentPageIds(1);
        sort($result);

        self::assertSame([1, 2, 4, 5], $result);
    }

    #[Test]
    public function getAllContentPageIdsReturnsEmptyArrayWhenRootPageDoesNotExist(): void
    {
        $subject = new PageRepository();

        self::assertSame([], $subject->getAllContentPageIds(999999));
    }

    #[Test]
    public function getChildPageIdsExcludesGivenDoktypes(): void
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $connection->insert('pages', ['uid' => 1, 'pid' => 0, 'doktype' => 1, 'title' => 'Root', 'sorting' => 0]);
        $connection->insert('pages', ['uid' => 2, 'pid' => 1, 'doktype' => 1, 'title' => 'Content', 'sorting' => 10]);
        $connection->insert('pages', ['uid' => 3, 'pid' => 1, 'doktype' => 4, 'title' => 'Shortcut', 'sorting' => 20]);
        $connection->insert('pages', ['uid' => 4, 'pid' => 1, 'doktype' => 254, 'title' => 'Folder', 'sorting' => 30]);

        $subject = new PageRepository();

        self::assertSame([2], $subject->getChildPageIds(1, [254, 199, 4, 7]));
        self::assertSame([2, 3], $subject->getChildPageIds(1, [254]));
        self::assertSame([2, 3, 4], $subject->getChildPageIds(1, []));
    }

    #[Test]
    public function getAllContentPageIdsExcludesShortcutsButDescendsThroughThem(): void
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $connection->insert('pages', ['uid' => 1, 'pid' => 0, 'doktype' => 1, 'title' => 'Root', 'sorting' => 0]);
        $connection->insert('pages', ['uid' => 2, 'pid' => 1, 'doktype' => 4, 'title' => 'Shortcut', 'sorting' => 10]);
        $connection->insert('pages', ['uid' => 3, 'pid' => 2, 'doktype' => 1, 'title' => 'Page Below Shortcut', 'sorting' => 10]);

        $subject = new PageRepository();

        $result = $subject->getAllContentPageIds(1, [254, 199, 4, 7]);
        sort($result);

        self::assertSame([1, 3], $result);
    }

    #[Test]
    public function childAndContentPageIdsLeaveOutTranslationsAndWorkspaceVersions(): void
    {
        // Tracking stores the default-language uid (language in language_uid), so page
        // translations never have their own pageviews and must not appear as pages without traffic.
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $connection->insert('pages', ['uid' => 1, 'pid' => 0, 'doktype' => 1, 'title' => 'Root', 'sorting' => 0]);
        $connection->insert('pages', ['uid' => 2, 'pid' => 1, 'doktype' => 1, 'title' => 'Seite', 'sorting' => 10]);
        $connection->insert('pages', ['uid' => 3, 'pid' => 1, 'doktype' => 1, 'title' => 'Page', 'sys_language_uid' => 1, 'l10n_parent' => 2, 'sorting' => 10]);
        $connection->insert('pages', ['uid' => 4, 'pid' => 1, 'doktype' => 1, 'title' => 'Draft', 't3ver_wsid' => 1, 'sorting' => 20]);
        $connection->insert('pages', ['uid' => 5, 'pid' => 0, 'doktype' => 1, 'title' => 'Root EN', 'sys_language_uid' => 1, 'l10n_parent' => 1, 'sorting' => 0]);

        $subject = new PageRepository();
        $contentPageIds = $subject->getAllContentPageIds(1);
        sort($contentPageIds);

        self::assertSame([2], $subject->getChildPageIds(1));
        self::assertSame([1, 2], $contentPageIds);
    }

    #[Test]
    public function getChildPageIdsShowsThePagesInsideFoldersInPageTreeOrder(): void
    {
        // Common layout (e.g. the datamints template): navigation folders directly below the root.
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $connection->insert('pages', ['uid' => 1, 'pid' => 0, 'doktype' => 1, 'title' => 'Root', 'sorting' => 0]);
        $connection->insert('pages', ['uid' => 2, 'pid' => 1, 'doktype' => 254, 'title' => 'Hauptmenü', 'sorting' => 10]);
        $connection->insert('pages', ['uid' => 3, 'pid' => 2, 'doktype' => 1, 'title' => 'Produkte', 'sorting' => 10]);
        $connection->insert('pages', ['uid' => 4, 'pid' => 3, 'doktype' => 1, 'title' => 'Thermostat (grandchild)', 'sorting' => 10]);
        $connection->insert('pages', ['uid' => 5, 'pid' => 2, 'doktype' => 1, 'title' => 'Services', 'sorting' => 20]);
        $connection->insert('pages', ['uid' => 6, 'pid' => 1, 'doktype' => 1, 'title' => 'Kontakt', 'sorting' => 20]);
        $connection->insert('pages', ['uid' => 7, 'pid' => 1, 'doktype' => 254, 'title' => 'Footer', 'sorting' => 30]);
        $connection->insert('pages', ['uid' => 8, 'pid' => 7, 'doktype' => 254, 'title' => 'Rechtliches', 'sorting' => 10]);
        $connection->insert('pages', ['uid' => 9, 'pid' => 8, 'doktype' => 1, 'title' => 'Impressum', 'sorting' => 10]);
        $connection->insert('pages', ['uid' => 10, 'pid' => 1, 'doktype' => 199, 'title' => 'Spacer', 'sorting' => 40]);
        $connection->insert('pages', ['uid' => 11, 'pid' => 2, 'doktype' => 1, 'title' => 'Hidden', 'hidden' => 1, 'sorting' => 30]);

        $subject = new PageRepository();

        self::assertSame([3, 5, 6, 9], $subject->getChildPageIds(1));
    }
}
