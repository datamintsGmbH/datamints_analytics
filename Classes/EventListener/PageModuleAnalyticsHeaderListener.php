<?php

declare(strict_types=1);

namespace Datamints\Analytics\EventListener;

use Datamints\Analytics\Configuration\AnalyticsSiteSettings;
use Datamints\Analytics\Domain\Repository\PageRepository;
use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\Service\AccessibleSiteResolver;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Controller\Event\ModifyPageLayoutContentEvent;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Prepends a small 7-day pageviews chart above the column view of the core
 * Page module (replaces the v11 "drawHeaderHook" of cms/layout/db_layout.php,
 * which no longer exists in TYPO3 v12+).
 */
#[AsEventListener(identifier: 'datamints-analytics/page-module-header')]
final class PageModuleAnalyticsHeaderListener
{
    public function __construct(
        private readonly SiteFinder $siteFinder,
        private readonly AccessibleSiteResolver $accessibleSiteResolver,
        private readonly PageRepository $pageRepository,
        private readonly SummaryRepository $summaryRepository,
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
        $this->pageRenderer->addCssFile('EXT:datamints_analytics/Resources/Public/Css/Analytics.css');

        $pageviewsSeries = $this->summaryRepository->getDailyPageviewsSeriesForPage($pageId, 7);
        $view = $this->backendViewFactory->create($request, ['datamints/analytics']);
        $view->assignMultiple([
            'pageviewsSeries' => $pageviewsSeries,
            'totalPageviews' => array_sum($pageviewsSeries),
            'analyticsModuleUrl' => (string)$this->uriBuilder->buildUriFromRoute('web_analytics', ['id' => $pageId]),
        ]);

        return $view->render('PageModule/HeaderChart');
    }
}
