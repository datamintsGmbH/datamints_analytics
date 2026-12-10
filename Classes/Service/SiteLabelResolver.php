<?php

declare(strict_types=1);

namespace Datamints\Analytics\Service;

use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Human-readable site names for lists that can span several sites: two pages
 * "Kontakt /kontakt" from different sites are otherwise indistinguishable.
 */
class SiteLabelResolver
{
    public function __construct(private readonly SiteFinder $siteFinder)
    {
    }

    /**
     * Website title of the site (default language, then site level), else its identifier.
     */
    public function getLabel(string $siteIdentifier): string
    {
        try {
            return $this->labelOf($this->siteFinder->getSiteByIdentifier($siteIdentifier));
        } catch (SiteNotFoundException) {
            return $siteIdentifier;
        }
    }

    /**
     * Adds a "site" label to every row - but only if the rows belong to more than
     * one site; otherwise the label is '' and the list looks as before.
     *
     * @template T of array
     * @param list<T> $rows
     * @return list<T&array{site: string}>
     */
    public function labelPagesIfMixed(array $rows, string $pageIdKey = 'page_id'): array
    {
        $labels = [];
        foreach ($rows as $index => $row) {
            $labels[$index] = $this->labelForPage((int)($row[$pageIdKey] ?? 0));
        }
        $mixed = count(array_unique(array_filter($labels, static fn (string $label): bool => $label !== ''))) > 1;
        foreach ($rows as $index => $row) {
            $rows[$index]['site'] = $mixed ? $labels[$index] : '';
        }

        return $rows;
    }

    private function labelForPage(int $pageId): string
    {
        if ($pageId <= 0) {
            return '';
        }
        try {
            return $this->labelOf($this->siteFinder->getSiteByPageId($pageId));
        } catch (SiteNotFoundException) {
            return '';
        }
    }

    private function labelOf(Site $site): string
    {
        $title = $site->getDefaultLanguage()->getWebsiteTitle();
        if ($title === '') {
            $title = (string)($site->getConfiguration()['websiteTitle'] ?? '');
        }

        return $title !== '' ? $title : $site->getIdentifier();
    }
}
