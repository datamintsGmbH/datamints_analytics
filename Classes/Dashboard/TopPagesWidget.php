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
 * Custom widget (not TYPO3 core's generic ListWidget) so the ranking can show
 * title/slug/a relative traffic bar with real markup - WidgetInterface's
 * renderWidgetContent() is explicitly unescaped, core's own ListWidget template
 * only ever renders a plain escaped `<li>{item}</li>`.
 */
class TopPagesWidget implements WidgetInterface, RequestAwareWidgetInterface, AdditionalCssInterface
{
    private ServerRequestInterface $request;

    public function __construct(
        private readonly WidgetConfigurationInterface $configuration,
        private readonly PageRankingDataProviderInterface $dataProvider,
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
            'pages' => $this->dataProvider->getRankedPages(),
            'configuration' => $this->configuration,
        ]);

        return $view->render('Widget/TopPages');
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
