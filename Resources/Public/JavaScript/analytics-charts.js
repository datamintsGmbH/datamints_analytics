/*
 * Renders Chart.js charts for the Analytics backend module and the page-module
 * header. Reuses the Chart.js library shipped with EXT:dashboard (import map
 * name "chart.js"), but does its own DOM scanning instead of Dashboard's
 * ChartInitializer, since that only reacts to the Dashboard-specific
 * "widgetContentRendered" event, which these views never dispatch.
 */
import { Chart, registerables } from 'chart.js';

Chart.register(...registerables);

/**
 * Every chart is fed a plain "label => value" dict from PHP
 * (e.g. {"mobile": 7, "desktop": 12} or {"2026-09-14": 3, "2026-09-15": 5}) -
 * this turns that into Chart.js's {labels, datasets} shape.
 */
function toChartData(dict, datasetLabel, backgroundColor) {
  const labels = Object.keys(dict);
  return {
    labels,
    datasets: [{
      label: datasetLabel,
      data: labels.map((key) => dict[key]),
      backgroundColor,
    }],
  };
}

function initializeCharts() {
  document.querySelectorAll('canvas[data-analytics-chart]:not([data-analytics-chart-initialized])').forEach((canvas) => {
    const context = canvas.getContext('2d');
    if (context === null) {
      return;
    }
    canvas.setAttribute('data-analytics-chart-initialized', '1');
    new Chart(context, {
      type: canvas.dataset.chartType,
      data: toChartData(
        JSON.parse(canvas.dataset.chartDict || '{}'),
        canvas.dataset.chartLabel,
        JSON.parse(canvas.dataset.chartColors || '[]'),
      ),
      options: { maintainAspectRatio: false },
    });
  });
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initializeCharts);
} else {
  initializeCharts();
}
