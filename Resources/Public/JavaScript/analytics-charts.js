/*
 * Renders Chart.js charts for the Analytics backend module and the page-module
 * header. Reuses the Chart.js library shipped with EXT:dashboard (import map
 * name "chart.js"), but does its own DOM scanning instead of Dashboard's
 * ChartInitializer, since that only reacts to the Dashboard-specific
 * "widgetContentRendered" event, which these views never dispatch.
 *
 * Colors are not passed in from the templates: every chart is themed here for
 * the active TYPO3 color scheme (light/dark) and re-themed live when the user
 * switches it.
 */
import { Chart, registerables } from 'chart.js';

Chart.register(...registerables);

/**
 * Categorical palette. The slot order is the colorblind-safety mechanism
 * (validated for adjacent-pair CVD separation in both modes) - do not reorder
 * or cycle. Dark is the same hues stepped for the dark surface, not an
 * automatic flip. Keep in sync with Classes/Dashboard/ChartColors.php.
 */
const PALETTE = {
  light: ['#6a4ce2', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#257de0', '#ec4647'],
  dark: ['#9887ef', '#e76624', '#00a888', '#d28e05', '#e24d8b', '#0aac23', '#338ced', '#eb6263'],
};
const NEUTRAL = { light: '#a3a3ad', dark: '#5c5c66' };
/** Entities that never get a series hue (the "rest" or the non-human share). */
const NEUTRAL_KEYS = ['other', 'bot'];
const OTHER_KEY = 'other';

const numberFormat = new Intl.NumberFormat('de-DE');
const shortDateFormat = new Intl.DateTimeFormat('de-DE', { day: '2-digit', month: '2-digit' });
const monthFormat = new Intl.DateTimeFormat('de-DE', { month: 'short', year: '2-digit' });
const longDateFormat = new Intl.DateTimeFormat('de-DE', { weekday: 'short', day: '2-digit', month: '2-digit', year: 'numeric' });

function isDarkMode(element) {
  const scheme = window.getComputedStyle(element).colorScheme || '';
  if (scheme.includes('dark') && !scheme.includes('light')) {
    return true;
  }
  if (scheme.includes('light') && !scheme.includes('dark')) {
    return false;
  }
  return window.matchMedia('(prefers-color-scheme: dark)').matches;
}

/** First non-transparent background behind the canvas - used for the gap between doughnut segments. */
function surfaceColor(element) {
  for (let node = element; node instanceof Element; node = node.parentElement) {
    const background = window.getComputedStyle(node).backgroundColor;
    if (background && background !== 'transparent' && !/rgba\(.*,\s*0\)$/.test(background)) {
      return background;
    }
  }
  return isDarkMode(element) ? '#1d1c21' : '#ffffff';
}

function theme(canvas) {
  const mode = isDarkMode(canvas) ? 'dark' : 'light';
  return {
    mode,
    palette: PALETTE[mode],
    neutral: NEUTRAL[mode],
    surface: surfaceColor(canvas),
    text: window.getComputedStyle(canvas).color,
    textVariant: mode === 'dark' ? 'rgba(255, 255, 255, 0.62)' : 'rgba(0, 0, 0, 0.6)',
    grid: mode === 'dark' ? 'rgba(255, 255, 255, 0.08)' : 'rgba(0, 0, 0, 0.07)',
  };
}

function withAlpha(hex, alpha) {
  const value = parseInt(hex.slice(1), 16);
  return `rgba(${(value >> 16) & 255}, ${(value >> 8) & 255}, ${value & 255}, ${alpha})`;
}

function parseIsoDate(label) {
  return /^\d{4}-\d{2}-\d{2}$/.test(label) ? new Date(`${label}T00:00:00`) : null;
}

/**
 * More than eight entities never get a generated ninth hue: the smallest ones
 * are folded into "Sonstige" instead.
 */
function foldToPalette(entries, size) {
  if (entries.length <= size) {
    return entries;
  }
  const sorted = [...entries].sort((a, b) => b[1] - a[1]);
  const kept = sorted.filter(([key]) => key !== OTHER_KEY).slice(0, size - 1);
  const restSum = sorted.filter((entry) => !kept.includes(entry)).reduce((sum, [, value]) => sum + value, 0);
  return [...kept, [OTHER_KEY, restSum]];
}

/**
 * Colour follows the entity, not its rank: an entity's slot is its position in
 * the label map (if the map is small enough to give every entity its own hue),
 * so "mobile" keeps its colour whether it is the biggest or the smallest share.
 */
function segmentColors(keys, labelMap, t) {
  const order = Object.keys(labelMap).filter((key) => !NEUTRAL_KEYS.includes(key));
  const useFixedSlots = order.length > 0
    && order.length <= t.palette.length
    && keys.every((key) => order.includes(key) || NEUTRAL_KEYS.includes(key));
  let rank = 0;
  return keys.map((key) => {
    if (NEUTRAL_KEYS.includes(key)) {
      return t.neutral;
    }
    const slot = useFixedSlots ? order.indexOf(key) : rank++;
    return t.palette[slot % t.palette.length];
  });
}

/** Draws the total in the middle of a doughnut. */
const centerTotalPlugin = {
  id: 'datamintsAnalyticsCenterTotal',
  afterDraw(chart, args, options) {
    if (!options.display) {
      return;
    }
    const arc = chart.getDatasetMeta(0).data[0];
    if (!arc) {
      return;
    }
    const total = chart.data.datasets[0].data.reduce((sum, value) => sum + value, 0);
    const { ctx } = chart;
    const fontFamily = Chart.defaults.font.family;
    ctx.save();
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillStyle = options.color;
    ctx.font = `600 18px ${fontFamily}`;
    ctx.fillText(numberFormat.format(total), arc.x, arc.y - 7);
    ctx.fillStyle = options.subColor;
    ctx.font = `12px ${fontFamily}`;
    ctx.fillText(options.label, arc.x, arc.y + 12);
    ctx.restore();
  },
};

function buildLineConfig(canvas, dict, t) {
  const labels = Object.keys(dict);
  const values = labels.map((key) => dict[key]);
  const color = t.palette[0];
  const isLongSeries = labels.length > 45;
  const dates = labels.map(parseIsoDate);

  return {
    type: 'line',
    data: {
      labels,
      datasets: [{
        label: canvas.dataset.chartLabel || '',
        data: values,
        borderColor: color,
        borderWidth: isLongSeries ? 1.5 : 2,
        tension: 0.3,
        fill: 'origin',
        backgroundColor: (context) => {
          const { chartArea, ctx } = context.chart;
          if (!chartArea) {
            return withAlpha(color, 0.12);
          }
          const gradient = ctx.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);
          gradient.addColorStop(0, withAlpha(color, t.mode === 'dark' ? 0.32 : 0.22));
          gradient.addColorStop(1, withAlpha(color, 0));
          return gradient;
        },
        pointRadius: isLongSeries ? 0 : 3,
        pointHoverRadius: 5,
        pointBackgroundColor: color,
        pointBorderColor: t.surface,
        pointBorderWidth: 2,
        pointHitRadius: 12,
      }],
    },
    options: {
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        // A single series needs no legend - the heading above the chart names it.
        legend: { display: false },
        tooltip: {
          callbacks: {
            title: (items) => {
              const date = dates[items[0].dataIndex];
              return date ? longDateFormat.format(date) : items[0].label;
            },
            label: (item) => ` ${numberFormat.format(item.parsed.y)} ${item.dataset.label}`,
          },
        },
      },
      scales: {
        x: {
          grid: { display: false },
          border: { color: t.grid },
          ticks: {
            color: t.textVariant,
            maxRotation: 0,
            // Long daily series: one tick per month start instead of evenly
            // skipped days (which would repeat or miss month labels).
            autoSkip: !isLongSeries,
            maxTicksLimit: isLongSeries ? undefined : 10,
            callback: (value, index) => {
              const date = dates[index];
              if (!date) {
                return labels[index];
              }
              if (isLongSeries) {
                return date.getDate() === 1 ? monthFormat.format(date) : null;
              }
              return shortDateFormat.format(date);
            },
          },
        },
        y: {
          beginAtZero: true,
          grid: { color: t.grid },
          border: { display: false },
          ticks: {
            color: t.textVariant,
            maxTicksLimit: canvas.parentElement.clientHeight < 160 ? 3 : 6,
            precision: 0,
            callback: (value) => numberFormat.format(value),
          },
        },
      },
    },
  };
}

function buildDoughnutConfig(canvas, dict, t) {
  const labelMap = JSON.parse(canvas.dataset.chartLabels || 'null') || {};
  const entries = foldToPalette(Object.entries(dict).filter(([, value]) => value > 0), t.palette.length);
  const keys = entries.map(([key]) => key);
  const fallbackLabels = { [OTHER_KEY]: 'Sonstige' };

  return {
    type: 'doughnut',
    data: {
      labels: keys.map((key) => labelMap[key] ?? fallbackLabels[key] ?? key),
      datasets: [{
        label: canvas.dataset.chartLabel || '',
        data: entries.map(([, value]) => value),
        backgroundColor: segmentColors(keys, labelMap, t),
        borderColor: t.surface,
        borderWidth: 2,
        hoverOffset: 4,
      }],
    },
    options: {
      maintainAspectRatio: false,
      cutout: '66%',
      layout: { padding: 4 },
      plugins: {
        legend: {
          position: 'bottom',
          labels: {
            color: t.text,
            usePointStyle: true,
            pointStyle: 'circle',
            boxWidth: 8,
            boxHeight: 8,
            padding: 12,
          },
        },
        tooltip: {
          callbacks: {
            label: (item) => {
              const total = item.dataset.data.reduce((sum, value) => sum + value, 0);
              const share = total > 0 ? Math.round((item.parsed / total) * 1000) / 10 : 0;
              return ` ${item.label}: ${numberFormat.format(item.parsed)} (${share.toLocaleString('de-DE')} %)`;
            },
          },
        },
        datamintsAnalyticsCenterTotal: {
          display: entries.length > 0,
          color: t.text,
          subColor: t.textVariant,
          label: canvas.dataset.chartTotalLabel || 'gesamt',
        },
      },
    },
    plugins: [centerTotalPlugin],
  };
}

/**
 * Stacked bars per day. The data is {labels: [Y-m-d], series: [{name, data, neutral}]};
 * a series' colour is its position in the palette (the server orders the categories
 * by size), a folded "Sonstige" series is neutral.
 */
function buildStackedBarConfig(canvas, chartData, t) {
  const labels = chartData.labels || [];
  const dates = labels.map(parseIsoDate);
  const isLongSeries = labels.length > 45;
  let slot = 0;

  return {
    type: 'bar',
    data: {
      labels,
      datasets: (chartData.series || []).map((series) => ({
        label: series.name,
        data: series.data,
        backgroundColor: series.neutral ? t.neutral : t.palette[slot++ % t.palette.length],
        borderWidth: 0,
        borderRadius: 0,
        maxBarThickness: 28,
      })),
    },
    options: {
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: {
          position: 'bottom',
          labels: {
            color: t.text,
            usePointStyle: true,
            pointStyle: 'rect',
            boxWidth: 8,
            boxHeight: 8,
            padding: 12,
          },
        },
        tooltip: {
          callbacks: {
            title: (items) => {
              const date = dates[items[0].dataIndex];
              return date ? longDateFormat.format(date) : items[0].label;
            },
            label: (item) => ` ${item.dataset.label}: ${numberFormat.format(item.parsed.y)}`,
          },
        },
      },
      scales: {
        x: {
          stacked: true,
          grid: { display: false },
          border: { color: t.grid },
          ticks: {
            color: t.textVariant,
            maxRotation: 0,
            autoSkip: !isLongSeries,
            maxTicksLimit: isLongSeries ? undefined : 10,
            callback: (value, index) => {
              const date = dates[index];
              if (!date) {
                return labels[index];
              }
              if (isLongSeries) {
                return date.getDate() === 1 ? monthFormat.format(date) : null;
              }
              return shortDateFormat.format(date);
            },
          },
        },
        y: {
          stacked: true,
          beginAtZero: true,
          grid: { color: t.grid },
          border: { display: false },
          ticks: {
            color: t.textVariant,
            maxTicksLimit: 6,
            precision: 0,
            callback: (value) => numberFormat.format(value),
          },
        },
      },
    },
  };
}

/**
 * Draws a dashed vertical line on every day the page was changed. Registered per chart
 * (not globally); colour and markers come from the plugin options, so re-theming via
 * chart.options keeps it in sync.
 */
const changeMarkersPlugin = {
  id: 'analyticsChangeMarkers',
  afterDatasetsDraw(chart, args, options) {
    const markers = options.markers || [];
    if (!markers.length) {
      return;
    }
    const { ctx, chartArea, scales } = chart;
    ctx.save();
    ctx.strokeStyle = options.color;
    ctx.lineWidth = 1;
    ctx.setLineDash([3, 3]);
    markers.forEach((marker) => {
      const x = scales.x.getPixelForValue(marker.index);
      ctx.beginPath();
      ctx.moveTo(x, chartArea.top);
      ctx.lineTo(x, chartArea.bottom);
      ctx.stroke();
    });
    ctx.restore();
  },
};

/**
 * Several line series over the same days (page module header: pageviews + visitors),
 * optionally with "page changed" markers: {labels, series: [{name, data}], markers: [{index, count}]}.
 */
function buildMultiLineConfig(canvas, chartData, t) {
  const labels = chartData.labels || [];
  const dates = labels.map(parseIsoDate);
  const markers = chartData.markers || [];
  const markerCount = new Map(markers.map((marker) => [marker.index, marker.count]));

  return {
    type: 'line',
    plugins: [changeMarkersPlugin],
    data: {
      labels,
      datasets: (chartData.series || []).map((series, slot) => {
        const color = t.palette[slot % t.palette.length];
        return {
          label: series.name,
          data: series.data,
          borderColor: color,
          backgroundColor: color,
          borderWidth: 2,
          borderDash: slot > 0 ? [4, 3] : [],
          tension: 0.3,
          fill: false,
          pointRadius: 0,
          pointHoverRadius: 4,
          pointHitRadius: 10,
        };
      }),
    },
    options: {
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        analyticsChangeMarkers: { markers, color: t.textVariant },
        legend: {
          position: 'bottom',
          labels: {
            color: t.text,
            usePointStyle: true,
            pointStyle: 'line',
            boxWidth: 16,
            boxHeight: 2,
            padding: 10,
            font: { size: 11 },
          },
        },
        tooltip: {
          callbacks: {
            title: (items) => {
              const date = dates[items[0].dataIndex];
              return date ? longDateFormat.format(date) : items[0].label;
            },
            label: (item) => ` ${item.dataset.label}: ${numberFormat.format(item.parsed.y)}`,
            footer: (items) => {
              const count = markerCount.get(items[0].dataIndex);
              if (!count) {
                return '';
              }
              return `Seite geändert (${count} ${count === 1 ? 'Änderung' : 'Änderungen'})`;
            },
          },
        },
      },
      scales: {
        x: {
          grid: { display: false },
          border: { color: t.grid },
          ticks: {
            color: t.textVariant,
            maxRotation: 0,
            autoSkip: true,
            maxTicksLimit: 8,
            callback: (value, index) => (dates[index] ? shortDateFormat.format(dates[index]) : labels[index]),
          },
        },
        y: {
          beginAtZero: true,
          grid: { color: t.grid },
          border: { display: false },
          ticks: {
            color: t.textVariant,
            maxTicksLimit: 3,
            precision: 0,
            callback: (value) => numberFormat.format(value),
          },
        },
      },
    },
  };
}

function buildConfig(canvas) {
  const dict = JSON.parse(canvas.dataset.chartDict || '{}');
  const t = theme(canvas);
  switch (canvas.dataset.chartType) {
    case 'doughnut':
      return buildDoughnutConfig(canvas, dict, t);
    case 'stacked-bar':
      return buildStackedBarConfig(canvas, dict, t);
    case 'multi-line':
      return buildMultiLineConfig(canvas, dict, t);
    default:
      return buildLineConfig(canvas, dict, t);
  }
}

function hasData(canvas) {
  // Set server-side where "something to show" is more than non-zero values (page module header).
  if (canvas.dataset.chartHasData !== undefined) {
    return canvas.dataset.chartHasData === '1';
  }
  const dict = JSON.parse(canvas.dataset.chartDict || '{}');
  if (canvas.dataset.chartType === 'stacked-bar' || canvas.dataset.chartType === 'multi-line') {
    return (dict.series || []).some((series) => series.data.some((value) => value > 0));
  }
  return Object.values(dict).some((value) => value > 0);
}

function initializeCharts() {
  document.querySelectorAll('canvas[data-analytics-chart]:not([data-analytics-chart-initialized])').forEach((canvas) => {
    const context = canvas.getContext('2d');
    if (context === null) {
      return;
    }
    canvas.setAttribute('data-analytics-chart-initialized', '1');
    if (!hasData(canvas)) {
      canvas.closest('.analytics-chart')?.classList.add('analytics-chart-empty');
      return;
    }
    new Chart(context, buildConfig(canvas));
  });
}

/** Re-theme every chart in place when the color scheme changes. */
function rethemeCharts() {
  document.querySelectorAll('canvas[data-analytics-chart-initialized]').forEach((canvas) => {
    const chart = Chart.getChart(canvas);
    if (!chart) {
      return;
    }
    const config = buildConfig(canvas);
    chart.data = config.data;
    chart.options = config.options;
    chart.update('none');
  });
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initializeCharts);
} else {
  initializeCharts();
}

window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', rethemeCharts);
new MutationObserver(rethemeCharts).observe(document.documentElement, {
  attributes: true,
  attributeFilter: ['data-color-scheme', 'data-theme'],
});
