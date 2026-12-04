<?php

declare(strict_types=1);

namespace Datamints\Analytics\EventListener;

use Datamints\Analytics\Configuration\AnalyticsSiteSettings;
use Datamints\Analytics\Configuration\EngagementSettings;
use Datamints\Analytics\Domain\Repository\PageRepository;
use Datamints\Analytics\Engagement\ScriptTagBuilder;
use Datamints\Analytics\Middleware\CollectMiddleware;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Http\ApplicationType;
use TYPO3\CMS\Core\Page\Event\BeforeJavaScriptsRenderingEvent;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Adds the engagement script to the footer JavaScripts. The tag only carries
 * values that are static per page and language, so it is page-cache safe.
 */
#[AsEventListener(identifier: 'datamints-analytics/engagement-script')]
final class EngagementScriptListener
{
    public function __construct(private readonly PageRepository $pageRepository)
    {
    }

    public function __invoke(BeforeJavaScriptsRenderingEvent $event): void
    {
        if ($event->isInline() || $event->isPriority()) {
            return;
        }
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        if (!$request instanceof ServerRequestInterface
            || !ApplicationType::fromRequest($request)->isFrontend()) {
            return;
        }
        $site = $request->getAttribute('site');
        $routing = $request->getAttribute('routing');
        $language = $request->getAttribute('language');
        if (!$site instanceof Site || !$routing instanceof PageArguments || !$language instanceof SiteLanguage) {
            return;
        }
        $settings = EngagementSettings::fromSite($site);
        if (!$settings->enabled || $settings->modules === []) {
            return;
        }
        // Same exclusions as the TrackingMiddleware: no pageview, nothing to enrich.
        $pageId = $routing->getPageId();
        $siteSettings = AnalyticsSiteSettings::fromSiteConfiguration($site->getConfiguration());
        if (in_array($pageId, $siteSettings->excludePageIds, true)
            || in_array($this->pageRepository->getDoktype($pageId), $siteSettings->excludeDoktypes, true)) {
            return;
        }

        $event->getAssetCollector()->addJavaScript(
            'datamints-analytics-engagement',
            'EXT:datamints_analytics/Resources/Public/JavaScript/Frontend/engagement.js',
            ScriptTagBuilder::build(
                $settings,
                CollectMiddleware::endpointPath($site),
                $pageId,
                $language->getLanguageId()
            )
        );
    }
}
