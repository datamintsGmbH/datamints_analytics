/*
 * 7/30-day switch of the analytics header in the page module. Both periods are
 * rendered server-side; this only shows one panel and hides the other.
 * Event delegation on the document, so it keeps working when the page module
 * re-renders its content.
 */
import { Chart } from 'chart.js';

document.addEventListener('click', (event) => {
  const button = event.target instanceof Element ? event.target.closest('.analytics-page-header [data-analytics-range]') : null;
  if (!button) {
    return;
  }
  const header = button.closest('.analytics-page-header');
  const range = button.dataset.analyticsRange;

  header.querySelectorAll('[data-analytics-range]').forEach((other) => {
    other.setAttribute('aria-pressed', other === button ? 'true' : 'false');
  });
  // "Details" opens the Analytics module with the same period.
  const detailsLink = header.querySelector('[data-analytics-details-link]');
  if (detailsLink && button.dataset.analyticsDetailsUrl) {
    detailsLink.href = button.dataset.analyticsDetailsUrl;
  }
  header.querySelectorAll('[data-analytics-range-panel]').forEach((panel) => {
    const visible = panel.dataset.analyticsRangePanel === range;
    panel.hidden = !visible;
    if (visible) {
      // A chart created inside a hidden panel has no size yet.
      panel.querySelectorAll('canvas').forEach((canvas) => Chart.getChart(canvas)?.resize());
    }
  });
});
