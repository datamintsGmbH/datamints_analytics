<?php

declare(strict_types=1);

namespace Datamints\Analytics\Dashboard;

use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\Service\AccessibleSiteResolver;
use Datamints\Analytics\Service\PageRankingBuilder;

class TopPagesDataProvider implements PageRankingDataProviderInterface
{
    /**
     * @var SummaryRepository
     */
    private $summaryRepository;

    /**
     * @var AccessibleSiteResolver
     */
    private $accessibleSiteResolver;

    /**
     * @var PageRankingBuilder
     */
    private $pageRankingBuilder;

    public function __construct(
        SummaryRepository $summaryRepository,
        AccessibleSiteResolver $accessibleSiteResolver,
        PageRankingBuilder $pageRankingBuilder
    ) {
        $this->summaryRepository = $summaryRepository;
        $this->accessibleSiteResolver = $accessibleSiteResolver;
        $this->pageRankingBuilder = $pageRankingBuilder;
    }

    /**
     * @return array<int, array{page_id: int, title: string, slug: string, pageviews: int, sharePercent: int}>
     */
    public function getRankedPages(): array
    {
        $pages = $this->summaryRepository->getTopPagesForSites(
            $this->accessibleSiteResolver->getAccessibleSiteIdentifiers(),
            7,
            10
        );

        $pageviewsByPageId = [];
        foreach ($pages as $page) {
            $pageviewsByPageId[$page['page_id']] = $page['pageviews'];
        }

        return $this->pageRankingBuilder->build($pageviewsByPageId);
    }
}
