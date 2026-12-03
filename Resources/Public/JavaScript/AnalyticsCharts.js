/*
 * Renders Chart.js charts for the Analytics backend module and the page-module
 * header. Reuses the same Chart.js library TYPO3's Dashboard widgets load
 * (TYPO3/CMS/Dashboard/Contrib/chartjs, Chart.js 2.9 in TYPO3 11), but does its
 * own DOM scanning instead of Dashboard's ChartInitializer, since
 * ChartInitializer only reacts to the Dashboard-specific "widgetContentRendered"
 * event, which these views never dispatch.
 *
 * Colors are not passed in from the templates but assigned here. The TYPO3 11
 * backend has no dark mode, so only the light steps of the palette are used
 * (the TYPO3 14 version of this extension also ships the dark steps).
 */
define(['require', 'exports', 'TYPO3/CMS/Dashboard/Contrib/chartjs'], function (require, exports, ChartModule) {
    'use strict';

    /**
     * Categorical palette (light steps). The slot order is the colorblind-safety
     * mechanism (validated for adjacent-pair CVD separation) - do not reorder or
     * cycle. Keep in sync with Classes/Dashboard/ChartColors.php.
     */
    var PALETTE = ['#6a4ce2', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#257de0', '#ec4647'];
    var NEUTRAL = '#a3a3ad';
    /** Entities that never get a series hue (the "rest" or the non-human share). */
    var NEUTRAL_KEYS = ['other', 'bot'];
    var OTHER_KEY = 'other';
    var TEXT_VARIANT = 'rgba(0, 0, 0, 0.6)';
    var GRID = 'rgba(0, 0, 0, 0.07)';
    var SURFACE = '#ffffff';

    var numberFormat = new Intl.NumberFormat('de-DE');
    var shortDateFormat = new Intl.DateTimeFormat('de-DE', { day: '2-digit', month: '2-digit' });
    var monthFormat = new Intl.DateTimeFormat('de-DE', { month: 'short', year: '2-digit' });
    var longDateFormat = new Intl.DateTimeFormat('de-DE', { weekday: 'short', day: '2-digit', month: '2-digit', year: 'numeric' });

    function resolveChartConstructor(module) {
        return module && module.__esModule ? module.default : module;
    }

    function withAlpha(hex, alpha) {
        var value = parseInt(hex.slice(1), 16);
        return 'rgba(' + ((value >> 16) & 255) + ', ' + ((value >> 8) & 255) + ', ' + (value & 255) + ', ' + alpha + ')';
    }

    function parseIsoDate(label) {
        return /^\d{4}-\d{2}-\d{2}$/.test(label) ? new Date(label + 'T00:00:00') : null;
    }

    function parseJson(value, fallback) {
        try {
            var parsed = JSON.parse(value || 'null');
            return parsed === null ? fallback : parsed;
        } catch (e) {
            return fallback;
        }
    }

    /**
     * More than eight entities never get a generated ninth hue: the smallest
     * ones are folded into "Sonstige" instead.
     */
    function foldToPalette(entries, size) {
        if (entries.length <= size) {
            return entries;
        }
        var sorted = entries.slice().sort(function (a, b) { return b[1] - a[1]; });
        var kept = sorted.filter(function (entry) { return entry[0] !== OTHER_KEY; }).slice(0, size - 1);
        var restSum = sorted
            .filter(function (entry) { return kept.indexOf(entry) === -1; })
            .reduce(function (sum, entry) { return sum + entry[1]; }, 0);
        return kept.concat([[OTHER_KEY, restSum]]);
    }

    /**
     * Colour follows the entity, not its rank: an entity's slot is its position
     * in the label map (if the map is small enough to give every entity its own
     * hue), so "mobile" keeps its colour whether it is the biggest or the
     * smallest share.
     */
    function segmentColors(keys, labelMap) {
        var order = Object.keys(labelMap).filter(function (key) { return NEUTRAL_KEYS.indexOf(key) === -1; });
        var useFixedSlots = order.length > 0
            && order.length <= PALETTE.length
            && keys.every(function (key) { return order.indexOf(key) !== -1 || NEUTRAL_KEYS.indexOf(key) !== -1; });
        var rank = 0;
        return keys.map(function (key) {
            if (NEUTRAL_KEYS.indexOf(key) !== -1) {
                return NEUTRAL;
            }
            var slot = useFixedSlots ? order.indexOf(key) : rank++;
            return PALETTE[slot % PALETTE.length];
        });
    }

    /** Fills the area below the line with a vertical fade once the chart area is known. */
    var gradientFillPlugin = {
        afterLayout: function (chart) {
            var options = chart.options.datamintsAnalyticsGradient;
            if (!options || !chart.chartArea) {
                return;
            }
            var gradient = chart.ctx.createLinearGradient(0, chart.chartArea.top, 0, chart.chartArea.bottom);
            gradient.addColorStop(0, withAlpha(options.color, 0.22));
            gradient.addColorStop(1, withAlpha(options.color, 0));
            chart.data.datasets[0].backgroundColor = gradient;
        }
    };

    /** Draws the total in the middle of a doughnut. */
    var centerTotalPlugin = {
        afterDraw: function (chart) {
            var options = chart.options.datamintsAnalyticsCenterTotal;
            if (!options) {
                return;
            }
            var area = chart.chartArea;
            var x = (area.left + area.right) / 2;
            var y = (area.top + area.bottom) / 2;
            var total = chart.data.datasets[0].data.reduce(function (sum, value) { return sum + value; }, 0);
            var ctx = chart.ctx;
            ctx.save();
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillStyle = options.color;
            ctx.font = '600 18px ' + options.fontFamily;
            ctx.fillText(numberFormat.format(total), x, y - 7);
            ctx.fillStyle = TEXT_VARIANT;
            ctx.font = '12px ' + options.fontFamily;
            ctx.fillText(options.label, x, y + 12);
            ctx.restore();
        }
    };

    function buildLineConfig(canvas, dict) {
        var labels = Object.keys(dict);
        var values = labels.map(function (key) { return dict[key]; });
        var color = PALETTE[0];
        var isLongSeries = labels.length > 45;
        var dates = labels.map(parseIsoDate);
        var isSmall = canvas.parentElement.clientHeight < 160;

        return {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    label: canvas.getAttribute('data-chart-label') || '',
                    data: values,
                    borderColor: color,
                    borderWidth: isLongSeries ? 1.5 : 2,
                    lineTension: 0.3,
                    fill: 'origin',
                    backgroundColor: withAlpha(color, 0.12),
                    pointRadius: isLongSeries ? 0 : 3,
                    pointHoverRadius: 5,
                    pointBackgroundColor: color,
                    pointBorderColor: SURFACE,
                    pointBorderWidth: 2,
                    pointHitRadius: 12
                }]
            },
            plugins: [gradientFillPlugin],
            options: {
                maintainAspectRatio: false,
                datamintsAnalyticsGradient: { color: color },
                // A single series needs no legend - the heading above the chart names it.
                legend: { display: false },
                hover: { mode: 'index', intersect: false },
                tooltips: {
                    mode: 'index',
                    intersect: false,
                    callbacks: {
                        title: function (items) {
                            var date = dates[items[0].index];
                            return date ? longDateFormat.format(date) : items[0].label;
                        },
                        label: function (item, data) {
                            return ' ' + numberFormat.format(item.yLabel) + ' ' + data.datasets[item.datasetIndex].label;
                        }
                    }
                },
                scales: {
                    xAxes: [{
                        gridLines: { display: false, drawBorder: true, color: GRID },
                        ticks: {
                            fontColor: TEXT_VARIANT,
                            maxRotation: 0,
                            // Long daily series: one tick per month start instead of
                            // evenly skipped days (which would repeat or miss months).
                            autoSkip: !isLongSeries,
                            maxTicksLimit: isLongSeries ? undefined : 10,
                            callback: function (value, index) {
                                var date = dates[index];
                                if (!date) {
                                    return value;
                                }
                                if (isLongSeries) {
                                    return date.getDate() === 1 ? monthFormat.format(date) : null;
                                }
                                return shortDateFormat.format(date);
                            }
                        }
                    }],
                    yAxes: [{
                        gridLines: { color: GRID, zeroLineColor: GRID, drawBorder: false },
                        ticks: {
                            fontColor: TEXT_VARIANT,
                            beginAtZero: true,
                            maxTicksLimit: isSmall ? 3 : 6,
                            precision: 0,
                            padding: 6,
                            callback: function (value) { return numberFormat.format(value); }
                        }
                    }]
                }
            }
        };
    }

    function buildDoughnutConfig(canvas, dict, Chart) {
        var labelMap = parseJson(canvas.getAttribute('data-chart-labels'), {});
        var entries = foldToPalette(
            Object.keys(dict).map(function (key) { return [key, dict[key]]; }).filter(function (entry) { return entry[1] > 0; }),
            PALETTE.length
        );
        var keys = entries.map(function (entry) { return entry[0]; });
        var fallbackLabels = { other: 'Sonstige' };
        var textColor = window.getComputedStyle(canvas).color;

        return {
            type: 'doughnut',
            data: {
                labels: keys.map(function (key) {
                    return labelMap[key] !== undefined ? labelMap[key] : (fallbackLabels[key] !== undefined ? fallbackLabels[key] : key);
                }),
                datasets: [{
                    label: canvas.getAttribute('data-chart-label') || '',
                    data: entries.map(function (entry) { return entry[1]; }),
                    backgroundColor: segmentColors(keys, labelMap),
                    borderColor: SURFACE,
                    borderWidth: 2
                }]
            },
            plugins: [centerTotalPlugin],
            options: {
                maintainAspectRatio: false,
                cutoutPercentage: 66,
                layout: { padding: 4 },
                datamintsAnalyticsCenterTotal: {
                    color: textColor,
                    fontFamily: Chart.defaults.global.defaultFontFamily,
                    label: canvas.getAttribute('data-chart-total-label') || 'gesamt'
                },
                legend: {
                    position: 'bottom',
                    labels: {
                        fontColor: textColor,
                        usePointStyle: true,
                        boxWidth: 8,
                        padding: 12
                    }
                },
                tooltips: {
                    callbacks: {
                        label: function (item, data) {
                            var values = data.datasets[0].data;
                            var value = values[item.index];
                            var total = values.reduce(function (sum, v) { return sum + v; }, 0);
                            var share = total > 0 ? Math.round((value / total) * 1000) / 10 : 0;
                            return ' ' + data.labels[item.index] + ': ' + numberFormat.format(value) + ' (' + share.toLocaleString('de-DE') + ' %)';
                        }
                    }
                }
            }
        };
    }

    function initializeCharts() {
        var Chart = resolveChartConstructor(ChartModule);
        var canvases = document.querySelectorAll('canvas[data-analytics-chart]:not([data-analytics-chart-initialized])');

        Array.prototype.forEach.call(canvases, function (canvas) {
            var context = canvas.getContext('2d');
            if (context === null) {
                return;
            }
            canvas.setAttribute('data-analytics-chart-initialized', '1');
            var dict = parseJson(canvas.getAttribute('data-chart-dict'), {});
            var hasData = Object.keys(dict).some(function (key) { return dict[key] > 0; });
            if (!hasData) {
                var container = canvas.closest('.analytics-chart');
                if (container) {
                    container.classList.add('analytics-chart-empty');
                }
                return;
            }
            var config = canvas.getAttribute('data-chart-type') === 'doughnut'
                ? buildDoughnutConfig(canvas, dict, Chart)
                : buildLineConfig(canvas, dict);
            new Chart(context, config);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializeCharts);
    } else {
        initializeCharts();
    }
});
