<?php

declare(strict_types=1);

namespace Datamints\Analytics\Dashboard;

use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Dashboard\Widgets\AdditionalCssInterface;
use TYPO3\CMS\Dashboard\Widgets\WidgetConfigurationInterface;
use TYPO3\CMS\Dashboard\Widgets\WidgetInterface;
use TYPO3\CMS\Fluid\View\StandaloneView;

/**
 * Custom widget (not TYPO3 core's generic ListWidget) so the ranking can show
 * title/slug/a relative traffic bar with real markup - WidgetInterface's
 * renderWidgetContent() is explicitly unescaped, core's own ListWidget template
 * only ever renders a plain escaped `<li>{item}</li>`.
 */
class TopPagesWidget implements WidgetInterface, AdditionalCssInterface
{
    /**
     * @var WidgetConfigurationInterface
     */
    private $configuration;

    /**
     * @var PageRankingDataProviderInterface
     */
    private $dataProvider;

    /**
     * @var StandaloneView
     */
    private $view;

    public function __construct(WidgetConfigurationInterface $configuration, PageRankingDataProviderInterface $dataProvider)
    {
        $this->configuration = $configuration;
        $this->dataProvider = $dataProvider;
        $this->view = GeneralUtility::makeInstance(StandaloneView::class);
        $this->view->setTemplatePathAndFilename(
            GeneralUtility::getFileAbsFileName('EXT:datamints_analytics/Resources/Private/Templates/Widget/TopPages.html')
        );
        $this->view->setLayoutRootPaths([
            GeneralUtility::getFileAbsFileName('EXT:dashboard/Resources/Private/Layouts/'),
        ]);
        $this->view->setPartialRootPaths([
            GeneralUtility::getFileAbsFileName('EXT:datamints_analytics/Resources/Private/Partials/'),
        ]);
    }

    public function renderWidgetContent(): string
    {
        $this->view->assignMultiple([
            'pages' => $this->dataProvider->getRankedPages(),
            'configuration' => $this->configuration,
        ]);

        return $this->view->render();
    }

    public function getCssFiles(): array
    {
        return ['EXT:datamints_analytics/Resources/Public/Css/TopPagesList.css'];
    }
}
