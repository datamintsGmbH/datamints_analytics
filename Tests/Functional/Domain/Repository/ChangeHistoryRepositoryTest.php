<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\Domain\Repository;

use Datamints\Analytics\Domain\Repository\ChangeHistoryRepository;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class ChangeHistoryRepositoryTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'dashboard',
        'scheduler',
    ];

    protected array $testExtensionsToLoad = [
        'typo3conf/ext/datamints_analytics',
    ];

    private ChangeHistoryRepository $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new ChangeHistoryRepository();

        $pages = $this->getConnectionPool()->getConnectionForTable('pages');
        $pages->insert('pages', ['uid' => 8, 'pid' => 1, 'title' => 'Page']);
        $pages->insert('pages', ['uid' => 9, 'pid' => 1, 'title' => 'Other page']);
        $pages->insert('pages', ['uid' => 80, 'pid' => 1, 'title' => 'Page EN', 'sys_language_uid' => 1, 'l10n_parent' => 8]);

        $content = $this->getConnectionPool()->getConnectionForTable('tt_content');
        $content->insert('tt_content', ['uid' => 30, 'pid' => 8, 'header' => 'deleted element', 'deleted' => 1]);
        $content->insert('tt_content', ['uid' => 31, 'pid' => 9, 'header' => 'element on other page']);
    }

    private function addHistory(string $table, int $recordUid, int $timestamp, int $workspace = 0): void
    {
        $this->getConnectionPool()->getConnectionForTable('sys_history')->insert('sys_history', [
            'tstamp' => $timestamp, 'tablename' => $table, 'recuid' => $recordUid,
            'actiontype' => 2, 'workspace' => $workspace, 'history_data' => '{}',
        ]);
    }

    #[Test]
    public function countsPageAndContentChangesPerDay(): void
    {
        $now = time();
        $this->addHistory('pages', 8, $now);
        $this->addHistory('pages', 8, $now);
        $this->addHistory('tt_content', 30, $now);
        $this->addHistory('tt_content', 31, $now);
        $this->addHistory('pages', 8, $now, 1);
        $this->addHistory('pages', 8, $now - 40 * 86400);

        self::assertSame(
            [gmdate('Y-m-d', $now) => 3],
            $this->subject->getChangeCountsByDay(8, $now - 30 * 86400)
        );
    }

    #[Test]
    public function countsChangesOfPageTranslations(): void
    {
        $now = time();
        $this->addHistory('pages', 80, $now);

        self::assertSame([gmdate('Y-m-d', $now) => 1], $this->subject->getChangeCountsByDay(8, $now - 86400));
    }
}
