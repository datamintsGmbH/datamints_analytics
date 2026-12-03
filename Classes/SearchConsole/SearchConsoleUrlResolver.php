<?php

declare(strict_types=1);

namespace Datamints\Analytics\SearchConsole;

use Datamints\Analytics\ContentContext\ContentContextResolverRegistry;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Routing\RouteNotFoundException;
use TYPO3\CMS\Core\Routing\SiteMatcher;
use TYPO3\CMS\Core\Routing\SiteRouteResult;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;

/**
 * Resolves a raw URL string, as returned by the Google Search Console API,
 * to a TYPO3 page ID plus (if the matched route carries plugin-ish
 * arguments) a content namespace/identifier - by running it through TYPO3's
 * own router rather than string-matching against page slugs. Routing
 * enhancers can make the public URL path look nothing like the page's raw
 * slug, so slug-matching would silently miss or misattribute results.
 *
 * Pure and uncached: every call performs a real routing match. Caching the
 * result is a separate concern owned by the class that reads/writes the
 * Search Console cache table.
 */
class SearchConsoleUrlResolver
{
    public function __construct(
        private readonly SiteMatcher $siteMatcher,
        private readonly ContentContextResolverRegistry $contentContextResolverRegistry
    ) {
    }

    /**
     * @return array{pageId: int, contentNamespace: ?string, contentIdentifier: ?string}
     */
    public function resolve(SiteInterface $site, string $url): array
    {
        $unresolved = ['pageId' => 0, 'contentNamespace' => null, 'contentIdentifier' => null];

        try {
            $normalizedUrl = $this->normalizeUrl($site, $url);
            $request = new ServerRequest(new Uri($normalizedUrl), 'GET');

            $routeResult = $this->siteMatcher->matchRequest($request);

            // SiteMatcher resolves against ALL configured sites, independently
            // of the $site the caller handed us. In a multi-site install, a
            // normalized URL can coincidentally match a *different* site's
            // base - PageRouter::matchRequest() would then happily resolve a
            // page from that other site's tree using $routeResult's tail,
            // silently misattributing the result instead of failing. Only
            // trust the match if SiteMatcher actually resolved the same site.
            if (
                !$routeResult instanceof SiteRouteResult
                || $routeResult->getSite()->getIdentifier() !== $site->getIdentifier()
            ) {
                return $unresolved;
            }

            $pageArguments = $site->getRouter()->matchRequest($request, $routeResult);

            if (!$pageArguments instanceof PageArguments) {
                return $unresolved;
            }
        } catch (RouteNotFoundException $exception) {
            return $unresolved;
        } catch (\Throwable $exception) {
            // Never let a malformed GSC URL or an edge case in TYPO3's router
            // bubble out of here - an unroutable URL is a normal, expected
            // outcome (e.g. a page that was renamed or deleted since Google
            // last crawled it), not an error.
            return $unresolved;
        }

        [$contentNamespace, $contentIdentifier] = $this->contentContextResolverRegistry->extractContext($pageArguments);

        return [
            'pageId' => $pageArguments->getPageId(),
            'contentNamespace' => $contentNamespace,
            'contentIdentifier' => $contentIdentifier,
        ];
    }

    /**
     * Google Search Console properties come in two flavours:
     * - a "Domain" property, which mixes http/https and www/non-www URLs
     *   into one result set
     * - a "URL prefix" property, which is an exact scheme+host match
     *
     * Either way, the URL must be normalized against the site's own base
     * (scheme, and a tolerated www. prefix mismatch) *before* it is handed
     * to the router, since TYPO3's SiteMatcher matches the request host
     * literally against the configured site base.
     */
    private function normalizeUrl(SiteInterface $site, string $url): string
    {
        $base = $site->getBase();
        $uri = new Uri($url);

        if ($this->stripWww(strtolower($uri->getHost())) !== $this->stripWww(strtolower($base->getHost()))) {
            // Not this site's host at all (ignoring www./scheme) - leave
            // untouched and let routing fail naturally for a zero pageId.
            return $url;
        }

        return (string)$uri->withScheme($base->getScheme())->withHost($base->getHost());
    }

    private function stripWww(string $host): string
    {
        return preg_replace('/^www\./', '', $host) ?? $host;
    }
}
