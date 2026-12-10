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
        return $this->getLabels([$siteIdentifier])[$siteIdentifier];
    }

    /**
     * Labels for several sites shown together: sites that share a title get their
     * identifier added ("Lumen Home (at)"), so the labels stay distinguishable.
     *
     * @param list<string> $siteIdentifiers
     * @return array<string, string> identifier => label
     */
    public function getLabels(array $siteIdentifiers): array
    {
        $titles = [];
        foreach ($siteIdentifiers as $identifier) {
            try {
                $titles[$identifier] = $this->labelOf($this->siteFinder->getSiteByIdentifier($identifier));
            } catch (SiteNotFoundException) {
                $titles[$identifier] = $identifier;
            }
        }

        return $this->disambiguate($titles);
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
        $siteOfRow = [];
        $titles = [];
        foreach ($rows as $index => $row) {
            $site = $this->siteOfPage((int)($row[$pageIdKey] ?? 0));
            $siteOfRow[$index] = $site?->getIdentifier();
            if ($site !== null) {
                $titles[$site->getIdentifier()] = $this->labelOf($site);
            }
        }
        $labels = count($titles) > 1 ? $this->disambiguate($titles) : [];
        foreach ($rows as $index => $row) {
            $rows[$index]['site'] = $labels[$siteOfRow[$index] ?? ''] ?? '';
        }

        return $rows;
    }

    /**
     * @param array<string, string> $titles identifier => title
     * @return array<string, string>
     */
    private function disambiguate(array $titles): array
    {
        $counts = array_count_values($titles);
        foreach ($titles as $identifier => $title) {
            if ($counts[$title] > 1 && $title !== $identifier) {
                $titles[$identifier] = $title . ' (' . $identifier . ')';
            }
        }

        return $titles;
    }

    private function siteOfPage(int $pageId): ?Site
    {
        if ($pageId <= 0) {
            return null;
        }
        try {
            return $this->siteFinder->getSiteByPageId($pageId);
        } catch (SiteNotFoundException) {
            return null;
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
