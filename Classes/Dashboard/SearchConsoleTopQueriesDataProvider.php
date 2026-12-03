<?php

declare(strict_types=1);

namespace Datamints\Analytics\Dashboard;

use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\Service\AccessibleSiteResolver;

class SearchConsoleTopQueriesDataProvider implements SearchConsoleQueryListDataProviderInterface
{
    private const DAYS = 28;
    private const LIMIT = 10;

    /**
     * @var SummaryRepository
     */
    private $summaryRepository;

    /**
     * @var AccessibleSiteResolver
     */
    private $accessibleSiteResolver;

    public function __construct(SummaryRepository $summaryRepository, AccessibleSiteResolver $accessibleSiteResolver)
    {
        $this->summaryRepository = $summaryRepository;
        $this->accessibleSiteResolver = $accessibleSiteResolver;
    }

    /**
     * @return array<int, array{query: string, clicks: int, impressions: int, ctr: float, position: float}>
     */
    public function getQueries(): array
    {
        return $this->summaryRepository->getTopSearchQueriesSiteWide(
            $this->accessibleSiteResolver->getAccessibleSiteIdentifiers(),
            self::DAYS,
            self::LIMIT
        );
    }
}
