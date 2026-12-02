<?php

declare(strict_types=1);

namespace Datamints\Analytics\ContentContext;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class NewsContentContextResolver implements ContentContextResolverInterface
{
    public function supports(string $pluginNamespace): bool
    {
        return $pluginNamespace === 'tx_news_pi1';
    }

    public function resolveLabel(string $pluginNamespace, string $identifier): ?string
    {
        [, $newsUid] = array_pad(explode(':', $identifier, 2), 2, null);
        if ($newsUid === null || !ctype_digit($newsUid)) {
            return null;
        }

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getConnectionForTable('tx_news_domain_model_news');

        $title = $connection->select(['title'], 'tx_news_domain_model_news', ['uid' => (int)$newsUid])->fetchOne();

        return $title !== false ? 'News: ' . $title : null;
    }
}
