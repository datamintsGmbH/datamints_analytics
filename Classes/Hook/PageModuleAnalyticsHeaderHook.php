<?php

declare(strict_types=1);

namespace Datamints\Analytics\Hook;

use Datamints\Analytics\Configuration\AnalyticsSiteSettings;
use Datamints\Analytics\Domain\Repository\PageRepository;
use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\Service\AccessibleSiteResolver;
use TYPO3\CMS\Backend\Controller\PageLayoutController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Fluid\View\StandaloneView;

/**
 * Registered as a "drawHeaderHook" for the core Page module
 * (cms/layout/db_layout.php, see ext_localconf.php) - the core calls
 * render() for every page shown there and prepends the returned HTML above
 * the column view.
 */
class PageModuleAnalyticsHeaderHook
{
    /**
     * @var SiteFinder
     */
    private $siteFinder;

    /**
     * @var AccessibleSiteResolver
     */
    private $accessibleSiteResolver;

    /**
     * @var PageRepository
     */
    private $pageRepository;

    /**
     * @var SummaryRepository
     */
    private $summaryRepository;

    /**
     * @var PageRenderer
     */
    private $pageRenderer;

    /**
     * @var UriBuilder
     */
    private $uriBuilder;

    public function __construct(
        SiteFinder $siteFinder,
        AccessibleSiteResolver $accessibleSiteResolver,
        PageRepository $pageRepository,
        SummaryRepository $summaryRepository,
        PageRenderer $pageRenderer,
        UriBuilder $uriBuilder
    ) {
        $this->siteFinder = $siteFinder;
        $this->accessibleSiteResolver = $accessibleSiteResolver;
        $this->pageRepository = $pageRepository;
        $this->summaryRepository = $summaryRepository;
        $this->pageRenderer = $pageRenderer;
        $this->uriBuilder = $uriBuilder;
    }

    /**
     * @param array<string,mixed> $params unused - the core hook call site passes an empty array
     */
    public function render(array $params, PageLayoutController $pObj): string
    {
        $pageId = (int)$pObj->id;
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

        $pageviewsSeries = $this->summaryRepository->getDailyPageviewsSeriesForPage($pageId, 7);

        $this->pageRenderer->loadRequireJsModule('TYPO3/CMS/DatamintsAnalytics/AnalyticsCharts');
        $this->pageRenderer->addCssFile('EXT:datamints_analytics/Resources/Public/Css/Analytics.css');

        $view = GeneralUtility::makeInstance(StandaloneView::class);
        $view->setTemplatePathAndFilename(
            GeneralUtility::getFileAbsFileName('EXT:datamints_analytics/Resources/Private/Templates/PageModule/HeaderChart.html')
        );
        $view->assignMultiple([
            'pageviewsSeries' => $pageviewsSeries,
            'totalPageviews' => array_sum($pageviewsSeries),
            'analyticsModuleUrl' => (string)$this->uriBuilder->buildUriFromRoute('web_analytics', ['id' => $pageId]),
        ]);

        return $view->render();
    }
}
