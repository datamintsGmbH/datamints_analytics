<?php

declare(strict_types=1);

namespace Datamints\Analytics\Service;

use TYPO3\CMS\Core\Site\SiteFinder;

class AccessibleSiteResolver
{
    /**
     * @var SiteFinder
     */
    private $siteFinder;

    public function __construct(SiteFinder $siteFinder)
    {
        $this->siteFinder = $siteFinder;
    }

    /**
     * @return string[]
     */
    public function getAccessibleSiteIdentifiers(): array
    {
        return array_map(static fn ($site) => $site->getIdentifier(), $this->getAccessibleSites());
    }

    /**
     * @return int[]
     */
    public function getAccessibleSiteRootPageIds(): array
    {
        return array_map(static fn ($site) => $site->getRootPageId(), $this->getAccessibleSites());
    }

    /**
     * @return \TYPO3\CMS\Core\Site\Entity\Site[]
     */
    private function getAccessibleSites(): array
    {
        $beUser = $GLOBALS['BE_USER'] ?? null;
        $sites = $this->siteFinder->getAllSites();

        if ($beUser === null || $beUser->isAdmin()) {
            return $sites;
        }

        return array_filter(
            $sites,
            static fn ($site) => $beUser->isInWebMount($site->getRootPageId()) !== null
        );
    }
}
