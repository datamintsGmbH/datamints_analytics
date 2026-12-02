/*
 * Renders Chart.js charts for the Analytics backend module. Reuses the same
 * Chart.js library TYPO3's Dashboard widgets load (TYPO3/CMS/Dashboard/Contrib/chartjs),
 * but does its own DOM scanning instead of Dashboard's ChartInitializer, since
 * ChartInitializer only reacts to the Dashboard-specific "widgetContentRendered"
 * event, which this plain backend module never dispatches.
 */
define(['require', 'exports', 'TYPO3/CMS/Dashboard/Contrib/chartjs'], function (require, exports, ChartModule) {
    'use strict';

    function resolveChartConstructor(module) {
        return module && module.__esModule ? module.default : module;
    }

    /**
     * Every chart on this module is fed a plain "label => value" dict from PHP
     * (e.g. {"mobile": 7, "desktop": 12} or {"2026-09-14": 3, "2026-09-15": 5}) -
     * this turns that into Chart.js's {labels, datasets} shape.
     */
    function toChartData(dict, datasetLabel, backgroundColor) {
        return {
            labels: Object.keys(dict),
            datasets: [{
                label: datasetLabel,
                data: Object.keys(dict).map(function (key) { return dict[key]; }),
                backgroundColor: backgroundColor
            }]
        };
    }

    function initializeCharts() {
        var Chart = resolveChartConstructor(ChartModule);
        var canvases = document.querySelectorAll('[data-analytics-chart]');

        canvases.forEach(function (canvas) {
            var type = canvas.getAttribute('data-chart-type');
            var dict = JSON.parse(canvas.getAttribute('data-chart-dict'));
            var label = canvas.getAttribute('data-chart-label');
            var colors = JSON.parse(canvas.getAttribute('data-chart-colors'));
            var context = canvas.getContext('2d');

            if (context !== null) {
                new Chart(context, {
                    type: type,
                    data: toChartData(dict, label, colors),
                    options: { maintainAspectRatio: false }
                });
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializeCharts);
    } else {
        initializeCharts();
    }
});
