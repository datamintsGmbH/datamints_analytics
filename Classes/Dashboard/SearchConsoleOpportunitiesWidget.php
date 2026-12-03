<?php

declare(strict_types=1);

namespace Datamints\Analytics\Dashboard;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Dashboard\Widgets\AdditionalCssInterface;
use TYPO3\CMS\Dashboard\Widgets\RequestAwareWidgetInterface;
use TYPO3\CMS\Dashboard\Widgets\WidgetConfigurationInterface;
use TYPO3\CMS\Dashboard\Widgets\WidgetInterface;

/**
 * Custom widget (not TYPO3 core's generic ListWidget) for the same reason as
 * TopPagesWidget: real markup for a ranked list with multiple columns, which
 * core's ListWidget template (plain escaped `<li>{item}</li>`) can't render.
 */
class SearchConsoleOpportunitiesWidget implements WidgetInterface, RequestAwareWidgetInterface, AdditionalCssInterface
{
    private ServerRequestInterface $request;

    public function __construct(
        private readonly WidgetConfigurationInterface $configuration,
        private readonly SearchConsoleOpportunityListDataProviderInterface $dataProvider,
        private readonly BackendViewFactory $backendViewFactory,
        private readonly array $options = [],
    ) {}

    public function setRequest(ServerRequestInterface $request): void
    {
        $this->request = $request;
    }

    public function renderWidgetContent(): string
    {
        // typo3/cms-dashboard provides the Widget/Widget layout, this package the
        // template and the PageRankingList partial.
        $view = $this->backendViewFactory->create($this->request, ['typo3/cms-dashboard', 'datamints/analytics']);
        $view->assignMultiple([
            'opportunities' => $this->dataProvider->getOpportunities(),
            'configuration' => $this->configuration,
        ]);

        return $view->render('Widget/SearchConsoleOpportunities');
    }

    public function getOptions(): array
    {
        return $this->options;
    }

    public function getCssFiles(): array
    {
        return ['EXT:datamints_analytics/Resources/Public/Css/TopPagesList.css'];
    }
}
