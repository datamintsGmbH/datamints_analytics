<?php

declare(strict_types=1);

namespace Datamints\Analytics\EventListener;

use Datamints\Analytics\Configuration\AnalyticsSiteSettings;
use Datamints\Analytics\Domain\Repository\PageRepository;
use Datamints\Analytics\Service\AccessibleSiteResolver;
use Datamints\Analytics\Service\PageHeaderDataBuilder;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Controller\Event\ModifyPageLayoutContentEvent;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Prepends a compact analytics header (KPI row with trends, pageviews/visitors chart with
 * "page changed" markers, 7/30-day switch) above the column view of the core Page module
 * (replaces the v11 "drawHeaderHook" of cms/layout/db_layout.php, which no longer exists in TYPO3 v12+).
 */
#[AsEventListener(identifier: 'datamints-analytics/page-module-header')]
final class PageModuleAnalyticsHeaderListener
{
    public function __construct(
        private readonly SiteFinder $siteFinder,
        private readonly AccessibleSiteResolver $accessibleSiteResolver,
        private readonly PageRepository $pageRepository,
        private readonly PageHeaderDataBuilder $pageHeaderDataBuilder,
        private readonly PageRenderer $pageRenderer,
        private readonly UriBuilder $uriBuilder,
        private readonly BackendViewFactory $backendViewFactory,
    ) {}

    public function __invoke(ModifyPageLayoutContentEvent $event): void
    {
        $request = $event->getRequest();
        $pageId = (int)($request->getQueryParams()['id'] ?? $request->getParsedBody()['id'] ?? 0);

        $content = $this->render($pageId, $request);
        if ($content !== '') {
            $event->addHeaderContent($content);
        }
    }

    public function render(int $pageId, ServerRequestInterface $request): string
    {
        if ($pageId === 0) {
            return '';
        }

        try {
            $site = $this->siteFinder->getSiteByPageId($pageId);
        } catch (\Throwable $exception) {
            return '';
        }

        $settings = AnalyticsSiteSettings::fromSiteConfiguration($site->getConfiguration());
        if (!$settings->enabled) {
            return '';
        }

        if (!in_array($site->getIdentifier(), $this->accessibleSiteResolver->getAccessibleSiteIdentifiers(), true)) {
            return '';
        }

        if (in_array($this->pageRepository->getDoktype($pageId), $settings->excludeDoktypes, true)) {
            return '';
        }

        $this->pageRenderer->loadJavaScriptModule('@datamints/analytics/analytics-charts.js');
        $this->pageRenderer->loadJavaScriptModule('@datamints/analytics/page-header.js');
        $this->pageRenderer->addCssFile('EXT:datamints_analytics/Resources/Public/Css/Analytics.css');

        // N days = the N complete days up to yesterday; the chart shows today as well.
        $ranges = $this->pageHeaderDataBuilder->buildRanges($pageId, [7, 30]);
        // The module's "7 Tage" period consists of the same complete days plus today.
        $detailsUrls = [];
        foreach (array_keys($ranges) as $range) {
            $detailsUrls[$range] = (string)$this->uriBuilder->buildUriFromRoute('web_analytics', ['id' => $pageId, 'days' => $range]);
        }

        $view = $this->backendViewFactory->create($request, ['datamints/analytics']);
        $view->assignMultiple([
            'ranges' => $ranges,
            'defaultRange' => 7,
            'detailsUrls' => $detailsUrls,
        ]);

        return $view->render('PageModule/HeaderChart');
    }
}
