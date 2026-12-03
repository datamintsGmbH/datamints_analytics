<?php

declare(strict_types=1);

namespace Datamints\Analytics\Dashboard;

use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Dashboard\Widgets\AdditionalCssInterface;
use TYPO3\CMS\Dashboard\Widgets\WidgetConfigurationInterface;
use TYPO3\CMS\Dashboard\Widgets\WidgetInterface;
use TYPO3\CMS\Fluid\View\StandaloneView;

/**
 * Custom widget (not TYPO3 core's generic ListWidget) for the same reason as
 * TopPagesWidget: real markup for a ranked list with multiple columns, which
 * core's ListWidget template (plain escaped `<li>{item}</li>`) can't render.
 */
class SearchConsoleQueryListWidget implements WidgetInterface, AdditionalCssInterface
{
    /**
     * @var WidgetConfigurationInterface
     */
    private $configuration;

    /**
     * @var SearchConsoleQueryListDataProviderInterface
     */
    private $dataProvider;

    /**
     * @var StandaloneView
     */
    private $view;

    public function __construct(WidgetConfigurationInterface $configuration, SearchConsoleQueryListDataProviderInterface $dataProvider)
    {
        $this->configuration = $configuration;
        $this->dataProvider = $dataProvider;
        $this->view = GeneralUtility::makeInstance(StandaloneView::class);
        $this->view->setTemplatePathAndFilename(
            GeneralUtility::getFileAbsFileName('EXT:datamints_analytics/Resources/Private/Templates/Widget/SearchConsoleQueryList.html')
        );
        $this->view->setLayoutRootPaths([
            GeneralUtility::getFileAbsFileName('EXT:dashboard/Resources/Private/Layouts/'),
        ]);
    }

    public function renderWidgetContent(): string
    {
        $this->view->assignMultiple([
            'queries' => $this->dataProvider->getQueries(),
            'configuration' => $this->configuration,
        ]);

        return $this->view->render();
    }

    public function getCssFiles(): array
    {
        return ['EXT:datamints_analytics/Resources/Public/Css/TopPagesList.css'];
    }
}
