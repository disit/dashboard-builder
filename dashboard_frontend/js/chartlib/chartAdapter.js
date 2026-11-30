/*
 * SnapChart: thin chart lifecycle adapter for the Highcharts -> ECharts migration (patches-echarts).
 *
 * This is NOT an options translator. Each widget builds native options for the chosen library
 * (buildHighchartsOptions() / buildEChartsOptions()) and uses SnapChart only for the lifecycle
 * and for the shared look (palette, theme, number/date format, threshold lines, export).
 *
 *   var lib = SnapChart.resolveLibrary(styleParameters.chartLibrary, "<?= $chartLibraryDefault ?>", true);
 *   if (!lib) { SnapChart.showNotAvailable(el); return; }
 *   var h = SnapChart.create(lib, el, lib === 'echarts' ? buildEChartsOptions(data) : buildHighchartsOptions(data));
 *   SnapChart.setData(h, 0, newData);  SnapChart.appendPoint(h, 0, [ts, v], {maxPoints: 500});
 *   SnapChart.resize(h);  SnapChart.exportImage(h, {filename: 'chart'});  SnapChart.dispose(h);
 *
 * Loaded by js/widgetsCommonFunctions.js together with echarts.min.js.
 */
(function (global) {
    'use strict';

    if (global.SnapChart) {
        return;
    }

    var LIBS = ['echarts', 'highcharts'];
    var HANDLE_KEY = '__snapChartHandle';

    // Highcharts 9 default colours, so ECharts charts look like the existing ones.
    var PALETTE = ['#7cb5ec', '#434348', '#90ed7d', '#f7a35c', '#8085e9',
                   '#f15c80', '#e4d354', '#2b908f', '#f45b5b', '#91e8e1'];

    var THEMES = {
        light: {text: '#333333', axis: '#666666', grid: '#e6e6e6', tooltipBg: 'rgba(247,247,247,0.95)', tooltipBorder: '#cccccc'},
        dark:  {text: '#e0e0e0', axis: '#bbbbbb', grid: '#444444', tooltipBg: 'rgba(40,40,40,0.95)', tooltipBorder: '#666666'}
    };

    // ---------- availability and render rule ----------

    function isHighchartsAvailable() {
        // snapChartDisabled = the stand-in loaded when highchartsEnabled = false (js/chartlib/highcharts-disabled/highcharts.js)
        return typeof global.Highcharts !== 'undefined' && typeof global.Highcharts.chart === 'function' &&
            !global.Highcharts.snapChartDisabled;
    }

    function isEChartsAvailable() {
        return typeof global.echarts !== 'undefined' && typeof global.echarts.init === 'function';
    }

    /**
     * Render rule: library = widget choice, else platform default (chartLibraryDefault).
     * Highcharts only if chosen AND loaded (highchartsEnabled). Otherwise ECharts if the widget has an
     * ECharts version. A widget with no ECharts version keeps Highcharts while it is loaded.
     * Returns 'echarts', 'highcharts' or null (= show SnapChart.showNotAvailable()).
     */
    /**
     * Test switch for THIS browser only (regression in both modes without saving widgets or changing the ini):
     *   localStorage['snapChart.forceLibrary'] = 'echarts' | 'highcharts' | 'no-highcharts'
     * 'no-highcharts' behaves like highchartsEnabled = false for the migrated widgets. Use SnapChart.forceLibrary(v)
     * (null clears it) and reload the page.
     */
    var FORCE_KEY = 'snapChart.forceLibrary';
    var FORCE_VALUES = ['echarts', 'highcharts', 'no-highcharts'];
    var forceNoticeShown = false;

    function getForcedLibrary() {
        try {
            var v = global.localStorage ? global.localStorage.getItem(FORCE_KEY) : null;
            if (FORCE_VALUES.indexOf(v) >= 0) {
                if (!forceNoticeShown && global.console) {
                    forceNoticeShown = true;
                    global.console.info('SnapChart: chart library forced to "' + v + '" in this browser (localStorage ' + FORCE_KEY + '). SnapChart.forceLibrary(null) clears it.');
                }
                return v;
            }
        } catch (e) {
            // storage blocked: no override
        }
        return null;
    }

    function forceLibrary(value) {
        try {
            if (FORCE_VALUES.indexOf(value) >= 0) {
                global.localStorage.setItem(FORCE_KEY, value);
            } else {
                global.localStorage.removeItem(FORCE_KEY);
            }
        } catch (e) {
            return null;
        }
        return getForcedLibrary();
    }

    function resolveLibrary(widgetChoice, platformDefault, hasEChartsVersion) {
        var forced = getForcedLibrary();
        if (forced === 'no-highcharts') {
            return (hasEChartsVersion && isEChartsAvailable()) ? 'echarts' : null;
        }
        if (forced) {
            widgetChoice = forced;
        }
        var lib = LIBS.indexOf(widgetChoice) >= 0 ? widgetChoice
                : (LIBS.indexOf(platformDefault) >= 0 ? platformDefault : 'echarts');
        if (lib === 'highcharts' && isHighchartsAvailable()) {
            return 'highcharts';
        }
        if (hasEChartsVersion && isEChartsAvailable()) {
            return 'echarts';
        }
        if (!hasEChartsVersion && isHighchartsAvailable()) {
            return 'highcharts';
        }
        return null;
    }

    // ---------- helpers ----------

    function toElement(container) {
        if (!container) {
            return null;
        }
        if (typeof container === 'string') {
            return document.getElementById(container.charAt(0) === '#' ? container.slice(1) : container);
        }
        if (container.jquery) {
            return container[0] || null;
        }
        return container;
    }

    function copyData(data) {
        return Array.isArray(data) ? data.slice() : [];
    }

    function seriesPatch(index, patch) {
        // ECharts merges the series array by index: empty objects leave the other series unchanged.
        var series = [];
        for (var i = 0; i < index; i++) {
            series.push({});
        }
        series.push(patch);
        return series;
    }

    function findHighchartsChart(el) {
        if (!isHighchartsAvailable() || !global.Highcharts.charts) {
            return null;
        }
        var charts = global.Highcharts.charts;
        for (var i = 0; i < charts.length; i++) {
            if (charts[i] && charts[i].renderTo === el) {
                return charts[i];
            }
        }
        return null;
    }

    // ---------- lifecycle ----------

    /**
     * Creates a chart in container (element, id, '#id' or jQuery object) with NATIVE options of lib.
     * Disposes a chart already in that container first. Returns a handle, or null if lib is not loaded.
     */
    function create(lib, container, options, createOptions) {
        var el = toElement(container);
        if (!el) {
            console.warn('SnapChart.create: container not found', container);
            return null;
        }
        dispose(el);
        createOptions = createOptions || {};

        var handle = {lib: lib, el: el, chart: null, data: []};

        if (lib === 'highcharts') {
            if (!isHighchartsAvailable()) {
                return null;
            }
            handle.chart = global.Highcharts.chart(el, options);
        } else if (lib === 'echarts') {
            if (!isEChartsAvailable()) {
                return null;
            }
            handle.chart = global.echarts.init(el, createOptions.theme || null, {renderer: createOptions.renderer || 'canvas'});
            handle.chart.setOption(options || {});
            for (var h = 0; h < createHooks.length; h++) {
                try { createHooks[h](handle.chart); } catch (e) { console.warn('SnapChart create hook', e); }
            }
            relayout(handle.chart);
            var series = (options && options.series) ? [].concat(options.series) : [];
            for (var i = 0; i < series.length; i++) {
                handle.data.push(copyData(series[i] && series[i].data));
            }
        } else {
            console.warn('SnapChart.create: unknown library', lib);
            return null;
        }

        el[HANDLE_KEY] = handle;
        return handle;
    }

    /** Returns the handle for a container or handle, or null. */
    function getHandle(target) {
        if (target && target.lib && target.el) {
            return target;
        }
        var el = toElement(target);
        return (el && el[HANDLE_KEY]) || null;
    }

    /** Returns the native chart object (Highcharts chart or ECharts instance) for a handle or container. */
    function getInstance(target) {
        var handle = getHandle(target);
        if (handle) {
            return handle.chart;
        }
        var el = toElement(target);
        if (!el) {
            return null;
        }
        if (isEChartsAvailable()) {
            var ec = global.echarts.getInstanceByDom(el);
            if (ec) {
                return ec;
            }
        }
        return findHighchartsChart(el);
    }

    /** Replaces the data of one series. */
    function setData(target, seriesIndex, data, redraw) {
        var handle = getHandle(target);
        if (!handle) {
            return;
        }
        seriesIndex = seriesIndex || 0;
        if (handle.lib === 'highcharts') {
            if (handle.chart.series[seriesIndex]) {
                handle.chart.series[seriesIndex].setData(data, redraw !== false);
            }
        } else {
            handle.data[seriesIndex] = copyData(data);
            handle.chart.setOption({series: seriesPatch(seriesIndex, {data: handle.data[seriesIndex]})});
        }
    }

    /**
     * Adds one point to a series (live data). opts.shift removes the first point;
     * opts.maxPoints removes the oldest points above that number.
     */
    function appendPoint(target, seriesIndex, point, opts) {
        var handle = getHandle(target);
        if (!handle) {
            return;
        }
        opts = opts || {};
        seriesIndex = seriesIndex || 0;
        if (handle.lib === 'highcharts') {
            var s = handle.chart.series[seriesIndex];
            if (!s) {
                return;
            }
            var shift = !!opts.shift || (opts.maxPoints > 0 && s.data.length >= opts.maxPoints);
            s.addPoint(point, opts.redraw !== false, shift);
        } else {
            var data = handle.data[seriesIndex] || (handle.data[seriesIndex] = []);
            data.push(point);
            if (opts.shift) {
                data.shift();
            }
            while (opts.maxPoints > 0 && data.length > opts.maxPoints) {
                data.shift();
            }
            handle.chart.setOption({series: seriesPatch(seriesIndex, {data: data})});
        }
    }

    /** Fits the chart to its container (after widget resize, fullscreen, header show/hide). */
    function resize(target) {
        var handle = getHandle(target);
        var chart = handle ? handle.chart : getInstance(target);
        if (!chart) {
            return;
        }
        if (typeof chart.reflow === 'function') {
            chart.reflow();
        } else if (typeof chart.resize === 'function') {
            chart.resize();
            relayout(chart);
        }
    }

    /**
     * ECharts legend at the bottom that wraps onto several rows like the Highcharts one, instead of paging.
     * Used when the widget sets legend: {type: 'plain', bottom: 0, snapWrap: true}: the grid bottom margin
     * grows by the height of the extra rows; a chart without a grid but with a radar (RadarSeries) gets its
     * radar moved up and shrunk instead, like Highcharts shrinks the plot area. Like Highcharts (horizontal legend limited to half the chart
     * height), a legend taller than half the chart falls back to paging ('scroll').
     * Called by create() and resize(); call it again after a full setOption(..., true).
     */
    // radar centre/radius as set by the widget (percent of the chart) recomputed for a height reduced by `extra` px
    function fitRadar(chart, base, extra) {
        var w = chart.getWidth(), h = chart.getHeight() - extra;
        var px = function (v, ref) {
            return (typeof v === 'string' && /%$/.test(v)) ? parseFloat(v) / 100 * ref : parseFloat(v);
        };
        if (!(w > 0) || !(h > 0)) {
            return;
        }
        var want = extra > 0
            ? {center: [base.center[0], Math.round(px(base.center[1], h))], radius: Math.max(10, Math.round(px(base.radius, Math.min(w, h) / 2)))}
            : {center: base.center, radius: base.radius};
        var cur = chart.getOption().radar[0];
        if (JSON.stringify([cur.center, cur.radius]) !== JSON.stringify([want.center, want.radius])) {
            chart.setOption({radar: want});
        }
    }

    // Fixes that change the ECharts look/behaviour register here (see FIXES.md and the blocks at the end):
    // createHooks run once on a new chart (event listeners), layoutSteps run after every layout (create,
    // resize, restore, SnapChart.fitLegend/relayout after a widget's own setOption).
    var createHooks = [];
    var layoutSteps = [];

    function chartOf(target) {
        var handle = getHandle(target);
        return handle ? handle.chart : (target && typeof target.getModel === 'function' ? target : getInstance(target));
    }

    function chartThemeValue(chart, name) {
        var dom = typeof chart.getDom === 'function' ? chart.getDom() : null;
        return dom && typeof global.getComputedStyle === 'function' ?
            global.getComputedStyle(dom).getPropertyValue(name).trim() : '';
    }

    function chartExportBackground(chart) {
        if (!chartThemeValue(chart, '--snap-chart-label-color')) {
            return '#ffffff';
        }
        return chartThemeValue(chart, '--wdgt-bg-color') || chartThemeValue(chart, '--bg-widget') || '#303030';
    }

    /** CSS lengths for chart text must be converted to numeric pixels for ECharts. */
    function themeFontSize(dom) {
        if (!dom || typeof global.getComputedStyle !== 'function') {
            return null;
        }
        var value = global.getComputedStyle(dom).getPropertyValue('--snap-chart-font-size').trim();
        var match = /^(\d*\.?\d+)(px|rem)$/.exec(value);
        if (!match) {
            return null;
        }
        var size = Number(match[1]);
        if (match[2] === 'rem') {
            var root = dom.ownerDocument && dom.ownerDocument.documentElement;
            size *= root ? parseFloat(global.getComputedStyle(root).fontSize) : NaN;
        }
        return Number.isFinite(size) && size > 0 ? size : null;
    }

    // The theme's Highcharts SVG rules have no effect on the ECharts canvas.
    function applyChartTheme(chart) {
        var color = chartThemeValue(chart, '--snap-chart-label-color');
        var font = chartThemeValue(chart, '--snap-chart-font-family');
        var size = themeFontSize(typeof chart.getDom === 'function' ? chart.getDom() : null);
        var option = chart.getOption();
        var patch = {};
        var gaugeColor = color && (chartThemeValue(chart, '--snap-chart-gauge-axis-color') || color);

        function fontFamily(style) {
            var current = style.fontFamily;
            return font || (current === 'Montserrat' || current === 'Verdana' ? current + ', sans-serif' : '');
        }

        function updateThemeTypography(style, stylePatch) {
            // The same theme CSS uses text-shadow: none for SVG text.
            if (size === null || style.snapKeepFontSize) {
                return;
            }
            if (style.fontSize !== size) {
                stylePatch.fontSize = size;
            }
            if (style.textShadowColor !== 'transparent') {
                stylePatch.textShadowColor = 'transparent';
            }
        }

        function update(component, styles, labelColor, gaugeStyles) {
            var changed = false;
            var items = (option[component] || []).map(function (item) {
                var itemPatch = {};
                if (!item) {
                    return itemPatch;
                }
                var isGauge = gaugeStyles && item.type === 'gauge';
                (isGauge ? styles.concat(gaugeStyles) : styles).forEach(function (name) {
                    var style = item[name] || {};
                    var stylePatch = {};
                    var family = fontFamily(style);
                    var value = isGauge && name === 'axisLabel' ? gaugeColor : labelColor;
                    if (value && style.color !== value) {
                        stylePatch.color = value;
                    }
                    if (family && style.fontFamily !== family) {
                        stylePatch.fontFamily = family;
                    }
                    updateThemeTypography(style, stylePatch);
                    if (style.rich) {
                        var richPatch = {};
                        Object.keys(style.rich).forEach(function (key) {
                            var richStyle = style.rich[key];
                            var richFont = richStyle && richStyle.fontFamily && fontFamily(richStyle);
                            var richStylePatch = {};
                            if (richFont && richStyle.fontFamily !== richFont) {
                                richStylePatch.fontFamily = richFont;
                            }
                            if (richStyle) {
                                updateThemeTypography(richStyle, richStylePatch);
                            }
                            if (Object.keys(richStylePatch).length) {
                                richPatch[key] = richStylePatch;
                            }
                        });
                        if (Object.keys(richPatch).length) {
                            stylePatch.rich = richPatch;
                        }
                    }
                    if (Object.keys(stylePatch).length) {
                        itemPatch[name] = stylePatch;
                        changed = true;
                    }
                });
                return itemPatch;
            });
            if (changed) {
                patch[component] = items;
            }
        }

        var textStyle = option.textStyle || {};
        var textStylePatch = {};
        var family = fontFamily(textStyle);
        if (family && family !== textStyle.fontFamily) {
            textStylePatch.fontFamily = family;
        }
        updateThemeTypography(textStyle, textStylePatch);
        if (Object.keys(textStylePatch).length) {
            patch.textStyle = textStylePatch;
        }
        ['xAxis', 'yAxis', 'angleAxis', 'radiusAxis'].forEach(function (axis) {
            update(axis, ['axisLabel', 'nameTextStyle'], color);
        });
        update('radar', ['axisName', 'axisLabel'], color);
        update('legend', ['textStyle', 'pageTextStyle'], color);
        update('title', ['textStyle', 'subtextStyle'], color);
        update('series', ['label'], '', ['axisLabel', 'title', 'detail']);
        if (Object.keys(patch).length) {
            chart.setOption(patch, {silent: true});
        }
    }

    /** Legend fit + every registered layout step. Exported as relayout and as fitLegend (older widget code). */
    function relayout(target) {
        var chart = chartOf(target);
        if (!chart || typeof chart.getModel !== 'function' || (chart.isDisposed && chart.isDisposed())) {
            return;
        }
        applyChartTheme(chart);
        fitLegend(chart);
        for (var i = 0; i < layoutSteps.length; i++) {
            try { layoutSteps[i](chart); } catch (e) { console.warn('SnapChart layout step', e); }
        }
    }

    function fitLegend(target) {
        var handle = getHandle(target);
        var chart = handle ? handle.chart : (target && typeof target.getModel === 'function' ? target : getInstance(target));
        if (!chart || typeof chart.getModel !== 'function' || typeof chart.getViewOfComponentModel !== 'function') {
            return;
        }
        try {
            var opt = chart.getOption();
            var lg = opt.legend && opt.legend[0], grid = opt.grid && opt.grid[0];
            var radar = opt.radar && opt.radar[0];
            var useGrid = !!(grid && typeof grid.bottom === 'number');
            if (!lg || !lg.snapWrap || lg.show === false || (!useGrid && !(radar && radar.center))) {
                return;
            }
            // snapWrap === true: options fresh from the widget -> remember its legend and grid margin.
            // After that the flag is 'fit', so the margins we set ourselves are not taken as the base.
            if (lg.snapWrap === true || !chart.__snapLegendOpt) {
                chart.__snapLegendBase = useGrid ? grid.bottom : {center: [].concat(radar.center), radius: radar.radius};
                chart.__snapLegendOpt = lg;
                chart.setOption({legend: {snapWrap: 'fit'}});
            }
            var base = chart.__snapLegendBase;
            // switching plain <-> scroll replaces the legend component and drops its options, so pass them all again
            var setType = function (type) {
                var o = {};
                for (var k in chart.__snapLegendOpt) {
                    if (Object.prototype.hasOwnProperty.call(chart.__snapLegendOpt, k)) {
                        o[k] = chart.__snapLegendOpt[k];
                    }
                }
                o.type = type;
                o.snapWrap = 'fit';
                o.selected = chart.getOption().legend[0].selected || {};
                delete o.scrollDataIndex;
                chart.setOption({legend: o});
            };
            if (lg.type !== 'plain') {
                setType('plain');
            }
            var view = chart.getViewOfComponentModel(chart.getModel().getComponent('legend'));
            var items = view && view.getContentGroup ? view.getContentGroup().children() : [];
            var minY = Infinity, maxY = -Infinity, bottomY = -Infinity;
            for (var i = 0; i < items.length; i++) {
                var r = items[i].getBoundingRect();
                minY = Math.min(minY, items[i].y);
                maxY = Math.max(maxY, items[i].y);
                bottomY = Math.max(bottomY, items[i].y + r.y + r.height);
            }
            var extra = items.length ? Math.round(maxY - minY) : 0;
            if (items.length && (bottomY - minY) > chart.getHeight() / 2) {
                setType('scroll');
                extra = 0;
            }
            if (useGrid) {
                if (chart.getOption().grid[0].bottom !== base + extra) {
                    chart.setOption({grid: {bottom: base + extra}});
                }
            } else if (!radar.snapHcPane) {
                fitRadar(chart, base, extra);
            }
        } catch (e) {
            console.warn('SnapChart.fitLegend', e);
        }
    }

    /**
     * Downloads the chart as PNG. Highcharts uses its exporting module; ECharts renders locally.
     * opts: filename, backgroundColor, pixelRatio.
     */
    function exportImage(target, opts) {
        var handle = getHandle(target);
        if (!handle) {
            return;
        }
        opts = opts || {};
        var filename = opts.filename || 'chart';
        if (handle.lib === 'highcharts') {
            if (typeof handle.chart.exportChart === 'function') {
                handle.chart.exportChart({type: 'image/png', filename: filename});
            }
            return;
        }
        var url = handle.chart.getDataURL({
            type: 'png',
            pixelRatio: opts.pixelRatio || 2,
            backgroundColor: opts.backgroundColor || chartExportBackground(handle.chart)
        });
        var a = document.createElement('a');
        a.href = url;
        a.download = filename + '.png';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
    }

    /** Destroys the chart in a handle or container. Must be called when a widget is removed. */
    function dispose(target) {
        var handle = getHandle(target);
        var el = handle ? handle.el : toElement(target);
        var chart = handle ? handle.chart : getInstance(target);
        if (chart) {
            try {
                if (typeof chart.destroy === 'function') {
                    chart.destroy();        // Highcharts
                } else if (typeof chart.dispose === 'function') {
                    chart.dispose();        // ECharts
                }
            } catch (e) {
                console.warn('SnapChart.dispose', e);
            }
        }
        if (el) {
            try {
                delete el[HANDLE_KEY];
            } catch (e) {
                el[HANDLE_KEY] = undefined;
            }
        }
    }

    /** Disposes every chart created by SnapChart inside a root element (e.g. a removed widget). */
    function disposeIn(root) {
        var el = toElement(root);
        if (!el) {
            return;
        }
        if (el[HANDLE_KEY]) {
            dispose(el);
        }
        var all = el.getElementsByTagName('*');
        var found = [];
        for (var i = 0; i < all.length; i++) {
            if (all[i][HANDLE_KEY]) {
                found.push(all[i]);
            }
        }
        for (var j = 0; j < found.length; j++) {
            dispose(found[j]);
        }
    }

    /** Message shown when neither library can draw this widget. */
    function showNotAvailable(container, message) {
        var el = toElement(container);
        if (!el) {
            return;
        }
        dispose(el);
        var box = document.createElement('div');
        box.className = 'snapChartNotAvailable';
        box.style.cssText = 'display:flex;align-items:center;justify-content:center;height:100%;width:100%;' +
            'text-align:center;padding:8px;box-sizing:border-box;font-size:13px;color:#888888;';
        box.textContent = message || 'Chart not available in this edition';
        el.innerHTML = '';
        el.appendChild(box);
    }

    // ---------- shared look ----------

    /**
     * Base ECharts option with the shared palette and theme. Widgets merge their own option on top.
     * opts: dark (bool), fontFamily, fontSize.
     */
    function echartsBaseOptions(opts) {
        opts = opts || {};
        var t = opts.dark ? THEMES.dark : THEMES.light;
        return {
            color: PALETTE.slice(),
            backgroundColor: 'transparent',
            textStyle: {color: t.text, fontFamily: opts.fontFamily || 'inherit', fontSize: opts.fontSize || 12},
            tooltip: {
                confine: true,
                backgroundColor: t.tooltipBg,
                borderColor: t.tooltipBorder,
                textStyle: {color: t.text}
            },
            animationDuration: 500
        };
    }

    /** Axis colours for the theme, for both libraries. */
    function themeColors(dark) {
        var t = dark ? THEMES.dark : THEMES.light;
        return {text: t.text, axis: t.axis, grid: t.grid};
    }

    /** Number format shared by both libraries (Intl), e.g. formatNumber(1234.5, 1) -> "1,234.5". */
    function formatNumber(value, decimals, locale) {
        var n = Number(value);
        if (value === null || value === undefined || value === '' || isNaN(n)) {
            return '';
        }
        var o = {};
        if (decimals !== undefined && decimals !== null && decimals !== '') {
            o.minimumFractionDigits = Number(decimals);
            o.maximumFractionDigits = Number(decimals);
        }
        try {
            return n.toLocaleString(locale || undefined, o);
        } catch (e) {
            return String(n);
        }
    }

    /** Date format shared by both libraries. Uses moment.js (loaded on dashboard pages) when present. */
    function formatDate(ts, pattern) {
        if (ts === null || ts === undefined || ts === '') {
            return '';
        }
        if (typeof global.moment === 'function') {
            return global.moment(ts).format(pattern || 'DD/MM/YYYY HH:mm');
        }
        var d = new Date(ts);
        return isNaN(d.getTime()) ? '' : d.toLocaleString();
    }

    /**
     * Threshold lines for both libraries from one list:
     * [{value: 30, color: '#ff0000', label: 'max', width: 1, dash: true}]
     * highcharts -> plotLines array (yAxis.plotLines); echarts -> markLine object (series.markLine).
     */
    function thresholdLines(lib, thresholds, axis) {
        thresholds = thresholds || [];
        if (lib === 'highcharts') {
            return thresholds.map(function (t) {
                return {
                    value: t.value,
                    color: t.color || '#ff0000',
                    width: t.width || 1,
                    dashStyle: t.dash ? 'Dash' : 'Solid',
                    zIndex: 5,
                    label: t.label ? {text: t.label, style: {color: t.color || '#ff0000'}} : undefined
                };
            });
        }
        var key = axis === 'x' ? 'xAxis' : 'yAxis';
        return {
            silent: true,
            symbol: 'none',
            data: thresholds.map(function (t) {
                var item = {
                    lineStyle: {color: t.color || '#ff0000', width: t.width || 1, type: t.dash ? 'dashed' : 'solid'},
                    label: t.label ? {show: true, formatter: String(t.label), color: t.color || '#ff0000'} : {show: false}
                };
                item[key] = t.value;
                return item;
            })
        };
    }

    // ---------- point click ----------

    /**
     * Nearest data point to pixel (x, y) of an ECharts chart: {seriesIndex, dataIndex, seriesName, value, color, dist}
     * or null if none is within maxDist px. Used to fire "point click" like Highcharts does on the hovered point,
     * also while the drag-to-zoom cursor is active (which swallows ECharts' own series click events).
     */
    function nearestPoint(chart, x, y, maxDist) {
        if (!chart || !chart.containPixel || !chart.containPixel({gridIndex: 0}, [x, y])) {
            return null;
        }
        var option = chart.getOption();
        var best = null;
        maxDist = maxDist || 40;
        (option.series || []).forEach(function (s, si) {
            var data = s.data || [];
            for (var di = 0; di < data.length; di++) {
                var v = data[di];
                if (v === null || v === undefined || (Array.isArray(v) && (v[1] === null || v[1] === undefined))) {
                    continue;
                }
                var px = null;
                try {
                    px = chart.convertToPixel({seriesIndex: si}, Array.isArray(v) ? v : [di, v]);
                } catch (e) {
                    return;
                }
                if (!px) {
                    continue;
                }
                var d = Math.sqrt(Math.pow(px[0] - x, 2) + Math.pow(px[1] - y, 2));
                if (d <= maxDist && (!best || d < best.dist)) {
                    best = {seriesIndex: si, dataIndex: di, seriesName: s.name, value: v, dist: d};
                }
            }
        });
        if (best) {
            try {
                best.color = chart.getModel().getSeriesByIndex(best.seriesIndex).getData().getVisual('style').stroke;
            } catch (e) {
                best.color = null;
            }
        }
        return best;
    }

    /**
     * Calls handler(point, zrEvent) on a plain click (not a drag) near a data point of an ECharts chart.
     * Returns a function that removes the listener.
     */
    function onPointClick(chart, handler, maxDist) {
        var zr = chart.getZr();
        var down = null;
        var onDown = function (e) { down = [e.offsetX, e.offsetY]; };
        var onUp = function (e) {
            if (!down) {
                return;
            }
            var moved = Math.abs(e.offsetX - down[0]) + Math.abs(e.offsetY - down[1]);
            down = null;
            if (moved > 4) {
                return;  // a drag (zoom selection), not a click
            }
            var p = nearestPoint(chart, e.offsetX, e.offsetY, maxDist);
            if (p) {
                handler(p, e);
            }
        };
        zr.on('mousedown', onDown);
        zr.on('mouseup', onUp);
        return function () {
            zr.off('mousedown', onDown);
            zr.off('mouseup', onUp);
        };
    }

    // ---------- context menu (widgetCtxMenu.php) ----------

    /**
     * Live restyle request from the context menu, for an ECharts widget: triggers the jQuery event
     * 'snapChartRestyle' on the chart container with change = {chartColor: c} or {chartLabelsColor: c}.
     * Migrated widgets listen to it and update their options. Does nothing for Highcharts charts.
     */
    function ctxMenuRestyle(container, change) {
        var el = toElement(container);
        var chart = el && global.echarts && global.echarts.getInstanceByDom(el);
        if (!chart || !global.jQuery) {
            return;
        }
        global.jQuery(el).trigger('snapChartRestyle', [change || {}]);
        applyChartTheme(chart);
    }

    /**
     * Chart object for the context menu, which was written for Highcharts ($(el).highcharts()).
     * Highcharts chart -> the chart itself. ECharts chart -> a small stand-in that turns the calls the
     * menu makes (series[0].update({color}), yAxis[0].addPlotBand({color}), yAxis[0].stops) into
     * ctxMenuRestyle(el, {chartColor}). No chart -> undefined, as before.
     */
    function ctxMenuChart(container) {
        var el = toElement(container);
        var hc = el ? findHighchartsChart(el) : null;
        if (hc) {
            return hc;
        }
        if (!el || !global.echarts || !global.echarts.getInstanceByDom(el)) {
            return undefined;
        }
        var setColor = function (color) {
            if (color) {
                ctxMenuRestyle(el, {chartColor: color});
            }
        };
        return {
            snapChartShim: true,
            series: [{update: function (opts) { setColor(opts && opts.color); }}],
            yAxis: [{
                min: null, max: null, stops: [[0, null]],
                removePlotBand: function () {},
                addPlotBand: function (band) { setColor(band && band.color); }
            }]
        };
    }

    /** Colour with opacity as rgba(), without needing Highcharts.Color (absent when Highcharts is off). */
    function colorWithOpacity(color, opacity) {
        if (global.Highcharts && typeof global.Highcharts.Color === 'function') {
            return global.Highcharts.Color(color).setOpacity(opacity).get('rgba');
        }
        if (global.echarts && global.echarts.color && typeof global.echarts.color.modifyAlpha === 'function') {
            return global.echarts.color.modifyAlpha(color, opacity);
        }
        return color;
    }

    global.SnapChart = {
        version: '0.8.0',
        fitLegend: relayout,
        relayout: relayout,
        nearestPoint: nearestPoint,
        onPointClick: onPointClick,
        forceLibrary: forceLibrary,
        getForcedLibrary: getForcedLibrary,
        ctxMenuChart: ctxMenuChart,
        ctxMenuRestyle: ctxMenuRestyle,
        colorWithOpacity: colorWithOpacity,
        LIBS: LIBS.slice(),
        palette: PALETTE.slice(),
        isHighchartsAvailable: isHighchartsAvailable,
        isEChartsAvailable: isEChartsAvailable,
        resolveLibrary: resolveLibrary,
        create: create,
        getHandle: getHandle,
        getInstance: getInstance,
        setData: setData,
        appendPoint: appendPoint,
        resize: resize,
        exportImage: exportImage,
        dispose: dispose,
        disposeIn: disposeIn,
        showNotAvailable: showNotAvailable,
        echartsBaseOptions: echartsBaseOptions,
        themeFontSize: themeFontSize,
        themeColors: themeColors,
        formatNumber: formatNumber,
        formatDate: formatDate,
        thresholdLines: thresholdLines
    };

    // ---------- fixes: one block per fix id, see FIXES.md (tools/rollback.sh F<n> removes one block) ----------
    var S = global.SnapChart;
    S.registerCreateHook = function (fn) { createHooks.push(fn); };
    S.registerLayoutStep = function (fn) { layoutSteps.push(fn); };
    S.chartOf = chartOf;
    S._createHooks = createHooks;  // read by the offline tests (tests/test_fix_*.js)
    // (slots F31-F40 added 23 Nov 2026 here, away from every fix block, so that no fix block touches them)
    // ---- slot F31 ----
    // ---- slot F32 ----
    // F32: a click on a data label sends that label's point to the CSBL code, like Highcharts (a label belongs to its
    // point's tracker); otherwise the nearest point of a series still shown in the legend. SnapChart.onPointClick took
    // the nearest point of any series: a click on a label could send another series' point (dashboard 72 C26: label
    // 25.53 of temp_sp -> 26.33 of temp_hitc), a series hidden from the legend could be picked, and it used the 2-D
    // distance (max 40 px) where Highcharts fires its hover point (nearest in x) for a click on a series tracker (the
    // line +- lineWidth / 2 + 10 px, a column, a label).
    (function () {
        var hiddenNames = function (chart) {
            var lg = (chart.getOption().legend || [])[0];
            return (lg && lg.selected) || {};
        };
        var pointOf = function (chart, si, di) {
            var s = chart.getOption().series[si], p = {seriesIndex: si, dataIndex: di, seriesName: s.name, value: (s.data || [])[di]};
            try {
                p.color = chart.getModel().getSeriesByIndex(si).getData().getVisual('style').stroke;
            } catch (e) {
                p.color = null;
            }
            return p;
        };
        var labelAt = function (chart, x, y) {  // of overlapping labels, the one whose centre is nearest to the click
            var hit = null, best = Infinity, hidden = hiddenNames(chart);
            chart.getModel().eachSeries(function (sm) {
                if (hidden[sm.name] === false) {
                    return;
                }
                var data = sm.getData();
                for (var k = 0; k < data.count(); k++) {
                    var el = data.getItemGraphicEl(k);
                    var t = el && (el.getSymbolPath ? el.getSymbolPath().getTextContent() : (el.getTextContent && el.getTextContent()));
                    if (!t || t.ignore || t.invisible || !t.style || !t.style.text) {
                        continue;
                    }
                    var r = t.getBoundingRect().clone();
                    r.applyTransform(t.getComputedTransform());
                    var dc = Math.abs(r.x + r.width / 2 - x) + Math.abs(r.y + r.height / 2 - y);
                    if (r.contain(x, y) && dc < best) {
                        best = dc;
                        hit = pointOf(chart, sm.seriesIndex, k);
                    }
                }
            });
            return hit;
        };
        // Highcharts' hover point (line series, findNearestPointBy 'x'): the point nearest in x, of equal x the nearest
        // in x and y
        var nearestShown = function (chart, x, y) {
            var best = null, hidden = hiddenNames(chart);
            (chart.getOption().series || []).forEach(function (s, si) {
                if (hidden[s.name] === false) {
                    return;
                }
                (s.data || []).forEach(function (v, di) {
                    if (v === null || v === undefined || (Array.isArray(v) && (v[1] === null || v[1] === undefined))) {
                        return;
                    }
                    var px = null;
                    try {
                        px = chart.convertToPixel({seriesIndex: si}, Array.isArray(v) ? v : [di, v]);
                    } catch (e) {
                        px = null;
                    }
                    if (!px) {
                        return;
                    }
                    var dx = Math.abs(px[0] - x), dr = Math.sqrt(Math.pow(px[0] - x, 2) + Math.pow(px[1] - y, 2));
                    if (!best || dx < best.dx - 0.5 || (Math.abs(dx - best.dx) <= 0.5 && dr < best.dr)) {
                        best = {si: si, di: di, dx: dx, dr: dr};
                    }
                });
            });
            return best ? pointOf(chart, best.si, best.di) : null;
        };
        // Highcharts fires a point click only when the click hits a series tracker: the line drawn lineWidth + 2 x 10 px
        // wide (tooltip.snap), a column, a marker or a data label (area fills do not track, trackByArea false)
        var onTracker = function (chart, x, y) {
            var hit = false, hidden = hiddenNames(chart);
            chart.getModel().eachSeries(function (sm) {
                if (hit || hidden[sm.name] === false) {
                    return;
                }
                var data = sm.getData(), k;
                if (sm.subType === 'bar') {
                    for (k = 0; k < data.count() && !hit; k++) {
                        var el = data.getItemGraphicEl(k);
                        if (el) {
                            var r = el.getBoundingRect().clone();
                            r.applyTransform(el.getComputedTransform());
                            hit = r.contain(x, y);
                        }
                    }
                    return;
                }
                if (sm.subType !== 'line') {
                    return;
                }
                var tol = Number(sm.get('snapHcTrackerTol')) || (Number(sm.get(['lineStyle', 'width'])) || 2) / 2 + 10;
                var step = sm.get('step'), pts = [];
                var flat = data.getLayout('points') || [];  // x0, y0, x1, y1, ... (NaN for null values)
                for (k = 0; k + 1 < flat.length; k += 2) {
                    var lay = [flat[k], flat[k + 1]];
                    if (isNaN(lay[0]) || isNaN(lay[1])) {
                        continue;
                    }
                    var prev = pts[pts.length - 1];
                    if (prev && step === 'start') {
                        pts.push([prev[0], lay[1]]);
                    } else if (prev && step === 'end') {
                        pts.push([lay[0], prev[1]]);
                    } else if (prev && step === 'middle') {
                        pts.push([(prev[0] + lay[0]) / 2, prev[1]], [(prev[0] + lay[0]) / 2, lay[1]]);
                    }
                    pts.push([lay[0], lay[1]]);
                }
                for (k = 0; k < pts.length && !hit; k++) {
                    var a = pts[k], b = pts[k + 1] || a, dx = b[0] - a[0], dy = b[1] - a[1], len2 = dx * dx + dy * dy;
                    var t = len2 ? Math.max(0, Math.min(1, ((x - a[0]) * dx + (y - a[1]) * dy) / len2)) : 0;
                    hit = Math.sqrt(Math.pow(a[0] + t * dx - x, 2) + Math.pow(a[1] + t * dy - y, 2)) <= tol;
                }
            });
            return hit;
        };
        S.onPointClick = function (chart, handler) {
            var zr = chart.getZr(), down = null;
            var onDown = function (e) { down = [e.offsetX, e.offsetY]; };
            var onUp = function (e) {
                if (!down) {
                    return;
                }
                var moved = Math.abs(e.offsetX - down[0]) + Math.abs(e.offsetY - down[1]);
                down = null;
                if (moved > 4 || !chart.containPixel({gridIndex: 0}, [e.offsetX, e.offsetY])) {
                    return;  // a drag (zoom selection) or outside the plot area
                }
                var q = labelAt(chart, e.offsetX, e.offsetY) ||
                    (onTracker(chart, e.offsetX, e.offsetY) ? nearestShown(chart, e.offsetX, e.offsetY) : null);
                if (q) {
                    handler(q, e);
                }
            };
            zr.on('mousedown', onDown);
            zr.on('mouseup', onUp);
            return function () {
                zr.off('mousedown', onDown);
                zr.off('mouseup', onUp);
            };
        };
    })();
    // ---- slot F33 ----
    // F33: mouse over a legend item dims the other series (opacity 0.2), like Highcharts' states.inactive. Geometric hit
    // test, since the legend items of a legend with selectedMode false do not react to the mouse.
    (function () {
        var OP = 0.2;
        var each = function (root, fn) {
            if (!root) { return; }
            fn(root);
            if (root.traverse) { root.traverse(fn); }
        };
        var dimEl = function (el, on) {
            var one = function (p) {
                if (!p || !p.style) { return; }
                if (on) {
                    if (p.__snapOp === undefined) { p.__snapOp = p.style.opacity === undefined || p.style.opacity === null ? 1 : p.style.opacity; }
                    p.setStyle('opacity', p.__snapOp * OP);
                } else if (p.__snapOp !== undefined) {
                    p.setStyle('opacity', p.__snapOp);
                    p.__snapOp = undefined;
                }
            };
            each(el, function (p) {
                one(p);
                var t = p.getTextContent && p.getTextContent();
                if (t) { one(t); }
            });
        };
        var legendItemAt = function (chart, x, y) {
            var found = null;
            chart.getModel().eachComponent('legend', function (lm) {
                if (found || lm.get('show') === false) { return; }
                var view = chart.getViewOfComponentModel(lm);
                each(view && view.group, function (g) {
                    if (found || !g.isGroup || g.__legendDataIndex === undefined) { return; }
                    var r = g.getBoundingRect().clone();
                    var m = g.getComputedTransform();
                    if (m) { r.applyTransform(m); }
                    var d = lm.getData()[g.__legendDataIndex];
                    if (d && r.contain(x, y)) { found = {name: d.get('name'), lm: lm}; }
                });
            });
            return found && found.name && found.lm.isSelected(found.name) ? found.name : null;
        };
        S.legendItemAt = legendItemAt;
        var apply = function (chart, name) {
            chart.getModel().eachSeries(function (sm) {
                var view = chart.getViewOfSeriesModel(sm), data = sm.getData(), raw = sm.get('data') || [];
                var perItem = sm.subType === 'radar' || sm.subType === 'pie' || raw.some(function (d) { return d && d.snapSeriesName !== undefined; });
                if (!view || !view.group) { return; }
                if (!perItem) {
                    dimEl(view.group, name !== null && sm.name !== name);
                    return;
                }
                for (var k = 0; k < data.count(); k++) {
                    var item = raw[data.getRawIndex(k)], n = (item && item.snapSeriesName) || data.getName(k);
                    var el = data.getItemGraphicEl(k);
                    if (el) { dimEl(el, name !== null && n !== name); }
                }
            });
        };
        S._legendDim = apply;  // read by the offline test
        S.registerCreateHook(function (chart) {
            var zr = chart.getZr(), cur = null;
            var set = function (name) {
                if (name === cur || chart.isDisposed()) { return; }
                apply(chart, null);
                cur = name;
                if (name !== null) { apply(chart, name); }
            };
            zr.on('mousemove', function (e) { set(legendItemAt(chart, e.offsetX, e.offsetY)); });
            zr.on('globalout', function () { set(null); });
            chart.on('legendselectchanged', function () { cur = null; apply(chart, null); });
        });
    })();
    // ---- slot F34 ----
    // F34: Highcharts' export menu (full screen, print, PNG, JPEG, PDF, SVG, CSV, XLS, data table) for a chart whose
    // toolbox has snapHcExport: true. Everything is made in the browser (no export server). CSV/XLS/table have the rows
    // of Highcharts' export-data module (getDataRows); checked against it in tests/hc.
    (function () {
        var LANG = {view: 'View data table', hide: 'Hide data table', full: 'View in full screen', exit: 'Exit from full screen'};
        var isNil = function (v) { return v === null || v === undefined || v === '-' || (typeof v === 'number' && isNaN(v)); };
        var pad = function (n) { return (n < 10 ? '0' : '') + n; };
        var fmtDate = function (ts, utc) {
            var d = new Date(ts), g = function (k) { return d[(utc ? 'getUTC' : 'get') + k](); };
            return g('FullYear') + '-' + pad(g('Month') + 1) + '-' + pad(g('Date')) + ' ' + pad(g('Hours')) + ':' + pad(g('Minutes')) + ':' + pad(g('Seconds'));
        };
        /** Rows of the data table: [header, row, row ...], like Highcharts' Chart.getDataRows(). */
        function exportRows(chart) {
            var o = chart.getOption(), xa = (o.xAxis || [])[0] || {}, ya = (o.yAxis || [])[0] || {};
            var horiz = ya.type === 'category' && xa.type !== 'category', cat = horiz ? ya : xa;
            var cats = cat.type === 'category' ? (cat.data || []) : null, time = cat.type === 'time';
            var lg = (o.legend || [])[0] || {}, sel = lg.selected || {}, series = [], byName = {};
            (o.series || []).forEach(function (s) {
                if (s.type !== 'line' && s.type !== 'bar') { return; }
                var ranked = (s.data || []).some(function (d) { return d && d.snapSeriesName !== undefined; });
                if (ranked || String(s.name).indexOf('__snapRank') === 0) {  // sorted BarSeries: values back to their series
                    (s.data || []).forEach(function (d, c) {
                        var t = d && byName[d.snapSeriesName];
                        if (t) { t.pts.push([c, d.value]); }
                    });
                    return;
                }
                var rec = {name: s.name, pts: (s.data || []).map(function (d, i) {
                    var v = d && typeof d === 'object' && !Array.isArray(d) ? d.value : d;
                    return Array.isArray(v) ? [horiz ? v[1] : v[0], horiz ? v[0] : v[1]] : [i, v];
                })};
                series.push(rec);
                byName[s.name] = rec;
            });
            var order = (lg.data || []).map(function (d) { return d && d.name !== undefined ? d.name : d; });
            if (order.length) {  // a stacked BarSeries is drawn in reverse order; the legend keeps the real one
                series = series.map(function (s, i) { var k = order.indexOf(s.name); return {s: s, k: k < 0 ? 1e6 + i : k}; })
                    .sort(function (a, b) { return a.k - b.k; }).map(function (r) { return r.s; });
            }
            series = series.filter(function (s) { return sel[s.name] !== false; });
            var rows = {}, list = [];
            series.forEach(function (s, c) {
                s.pts.forEach(function (p) {
                    var x = p[0] instanceof Date ? p[0].getTime() : p[0], key = String(x);
                    if (!rows[key]) { list.push(rows[key] = {x: x, v: []}); }
                    rows[key].v[c] = isNil(p[1]) ? null : p[1];
                });
            });
            list.sort(function (a, b) { return a.x - b.x; });
            var out = [[(horiz ? null : xa.name) || (time ? 'DateTime' : 'Category')].concat(series.map(function (s) { return s.name; }))];
            list.forEach(function (r) {
                var c0 = time ? fmtDate(r.x, o.useUTC) : (cats && cats[r.x] !== undefined ? (cats[r.x].value !== undefined ? cats[r.x].value : cats[r.x]) : r.x);
                var row = [c0];
                for (var i = 0; i < r.v.length; i++) { row.push(r.v[i]); }
                out.push(row);
            });
            return out;
        }
        function localPoint() { return (1.1).toLocaleString()[1]; }
        function exportCSV(chart) {  // decimal point of the browser's locale, ';' between the items when it is a comma
            var dp = localPoint(), sep = dp === ',' ? ';' : ',';
            return exportRows(chart).map(function (row) {
                return row.map(function (v) {
                    if (typeof v === 'string') { return '"' + v.replace(/"/g, '""') + '"'; }
                    return typeof v === 'number' ? (dp !== '.' ? v.toString().replace('.', dp) : v) : '';
                }).join(sep);
            }).join('\n');
        }
        function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
        function exportTable(chart, local) {
            var rows = exportRows(chart), dp = local ? localPoint() : '.', n = 0;
            rows.forEach(function (r) { n = Math.max(n, r.length); });
            var cell = function (tag, scope, v) {
                var t = isNil(v) ? '' : v, cls = 'text';
                if (typeof t === 'number') { t = t.toString(); if (dp === ',') { t = t.replace('.', dp); } cls = 'number'; } else if (!v) { cls = 'empty'; }
                return '<' + tag + ' class="' + cls + '"' + (scope ? ' scope="' + scope + '"' : '') + '>' + esc(t) + '</' + tag + '>';
            };
            var html = '<table><caption class="highcharts-table-caption">Chart</caption><thead><tr>' +
                rows[0].map(function (h) { return cell('th', 'col', h); }).join('') + '</tr></thead><tbody>';
            rows.slice(1).forEach(function (r) {
                html += '<tr>';
                for (var j = 0; j < n; j++) { html += cell(j ? 'td' : 'th', j ? null : 'row', r[j]); }
                html += '</tr>';
            });
            return html + '</tbody></table>';
        }
        function exportXLS(chart) {
            return '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">' +
                '<head><!--[if gte mso 9]><xml><x:ExcelWorkbook><x:ExcelWorksheets><x:ExcelWorksheet><x:Name>Ark1</x:Name>' +
                '<x:WorksheetOptions><x:DisplayGridlines/></x:WorksheetOptions></x:ExcelWorksheet></x:ExcelWorksheets></x:ExcelWorkbook></xml><![endif]-->' +
                '<style>td{border:none;font-family: Calibri, sans-serif;} .number{mso-number-format:"0.00";} .text{ mso-number-format:"\\@";}</style>' +
                '<meta name=ProgId content=Excel.Sheet><meta charset=UTF-8></head><body>' + exportTable(chart, true) + '</body></html>';
        }
        function exportSVG(chart) {
            var o = chart.getOption(), m = chart.getModel();
            o.toolbox = [];
            o.dataZoom = [];
            o.animation = false;
            o.backgroundColor = chartExportBackground(chart);
            var ext = (o.xAxis || []).map(function (a, i) {
                var ax = m.getComponent('xAxis', i);
                return a.type === 'category' || !ax || !ax.axis ? null : ax.axis.scale.getExtent();
            });
            var c = global.echarts.init(null, null, {renderer: 'svg', ssr: true, width: chart.getWidth(), height: chart.getHeight()});
            try {
                c.setOption(o);
                relayout(c);
                c.setOption({xAxis: ext.map(function (e) { return e ? {min: e[0], max: e[1]} : {}; })});  // the zoomed part
                return c.renderToSVGString();
            } finally {
                c.dispose();
            }
        }
        function image(chart, type) {
            return chart.getDataURL({type: type, pixelRatio: 2, backgroundColor: chartExportBackground(chart), excludeComponents: ['toolbox']});
        }
        /** One-page PDF with a JPEG (bytes as a binary string), w x h CSS px (1 px = 0.75 pt). */
        function pdfOf(jpeg, w, h, pw, ph) {
            var out = '%PDF-1.4\n%\xE2\xE3\xCF\xD3\n', off = [], W = (w * 0.75).toFixed(2), H = (h * 0.75).toFixed(2);
            var body = 'q ' + W + ' 0 0 ' + H + ' 0 0 cm /I Do Q';
            [
                '<< /Type /Catalog /Pages 2 0 R >>',
                '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' + W + ' ' + H + '] /Resources << /XObject << /I 5 0 R >> >> /Contents 4 0 R >>',
                '<< /Length ' + body.length + ' >>\nstream\n' + body + '\nendstream',
                '<< /Type /XObject /Subtype /Image /Width ' + pw + ' /Height ' + ph + ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' + jpeg.length + ' >>\nstream\n' + jpeg + '\nendstream'
            ].forEach(function (obj, i) {
                off.push(out.length);
                out += (i + 1) + ' 0 obj\n' + obj + '\nendobj\n';
            });
            var xref = out.length;
            out += 'xref\n0 6\n0000000000 65535 f \n' + off.map(function (n) { return ('0000000000' + n).slice(-10) + ' 00000 n \n'; }).join('');
            return out + 'trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n' + xref + '\n%%EOF\n';
        }
        function exportPDF(chart) {
            var ratio = 2, w = chart.getWidth(), h = chart.getHeight();
            return pdfOf(atob(image(chart, 'jpeg').split(',')[1]), w, h, Math.round(w * ratio), Math.round(h * ratio));
        }
        function save(content, type, name) {
            var a = document.createElement('a'), url = null;
            if (/^data:/.test(content)) {
                a.href = content;
            } else {
                url = URL.createObjectURL(new Blob([content], {type: type}));
                a.href = url;
            }
            a.download = name;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            if (url) { setTimeout(function () { URL.revokeObjectURL(url); }, 10000); }
        }
        function bytes(s) {
            var u = new Uint8Array(s.length);
            for (var i = 0; i < s.length; i++) { u[i] = s.charCodeAt(i) & 255; }
            return u;
        }
        function print(chart) {
            var f = document.createElement('iframe');
            f.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0';
            document.body.appendChild(f);
            var d = f.contentWindow.document;
            d.open();
            d.write('<html><body style="margin:0"><img style="max-width:100%"></body></html>');
            d.close();
            var img = d.querySelector('img');
            img.onload = function () {
                f.contentWindow.focus();
                f.contentWindow.print();
                setTimeout(function () { if (f.parentNode) { f.parentNode.removeChild(f); } }, 60000);
            };
            img.src = image(chart, 'png');
        }
        function fullscreen(chart, el) {
            if (document.fullscreenElement) { document.exitFullscreen(); return; }
            if (!el.requestFullscreen) { return; }
            var bg = el.style.background;
            var onChange = function () {
                if (document.fullscreenElement === el) {
                    el.style.background = chartExportBackground(chart);
                } else {
                    el.style.background = bg;
                    document.removeEventListener('fullscreenchange', onChange);
                }
                setTimeout(function () { if (!chart.isDisposed()) { chart.resize(); relayout(chart); } }, 100);
            };
            document.addEventListener('fullscreenchange', onChange);
            var p = el.requestFullscreen();
            if (p && p.catch) { p.catch(function () { document.removeEventListener('fullscreenchange', onChange); }); }
        }
        function table(chart, el) {
            var old = el.nextElementSibling;
            if (old && old.classList.contains('snap-data-table')) { old.parentNode.removeChild(old); return; }
            var div = document.createElement('div');
            div.className = 'highcharts-data-table snap-data-table';
            div.innerHTML = exportTable(chart, false);
            el.parentNode.insertBefore(div, el.nextSibling);
        }
        S.exportRows = exportRows;
        S.exportCSV = exportCSV;
        S.exportTable = exportTable;
        S.exportXLS = exportXLS;
        S.exportSVG = exportSVG;
        S.exportPDF = exportPDF;
        S._pdfOf = pdfOf;
        var menu = null;
        function closeMenu() {
            if (!menu) { return; }
            if (menu.parentNode) { menu.parentNode.removeChild(menu); }
            menu = null;
            document.removeEventListener('mousedown', outside, true);
        }
        function outside(e) { if (menu && !menu.contains(e.target) && !(e.target.closest && e.target.closest('.snap-export-btn'))) { closeMenu(); } }
        function openMenu(chart, el, btn) {
            var t = el.nextElementSibling, shown = t && t.classList.contains('snap-data-table');
            var items = [
                [document.fullscreenElement ? LANG.exit : LANG.full, function () { fullscreen(chart, el); }],
                ['Print chart', function () { print(chart); }], null,
                ['Download PNG image', function () { save(image(chart, 'png'), '', 'chart.png'); }],
                ['Download JPEG image', function () { save(image(chart, 'jpeg'), '', 'chart.jpeg'); }],
                ['Download PDF document', function () { save(bytes(exportPDF(chart)), 'application/pdf', 'chart.pdf'); }],
                ['Download SVG vector image', function () { save(exportSVG(chart), 'image/svg+xml', 'chart.svg'); }], null,
                ['Download CSV', function () { save('\uFEFF' + exportCSV(chart), 'text/csv', 'chart.csv'); }],
                ['Download XLS', function () { save('\uFEFF' + exportXLS(chart), 'application/vnd.ms-excel', 'chart.xls'); }],
                [shown ? LANG.hide : LANG.view, function () { table(chart, el); }]
            ];
            menu = document.createElement('div');
            menu.className = 'snap-export-menu';
            menu.style.cssText = 'position:fixed;z-index:100000;background:#fff;border:1px solid #999;padding:5px 0;box-shadow:3px 3px 10px #888;font:11px "Lucida Grande","Lucida Sans Unicode",Arial,Helvetica,sans-serif;color:#333;white-space:nowrap';
            items.forEach(function (it) {
                var d = document.createElement(it ? 'div' : 'hr');
                if (it) {
                    d.textContent = it[0];
                    d.style.cssText = 'padding:0.5em 1em;cursor:pointer;background:none;color:#333';
                    d.onmouseenter = function () { d.style.background = '#335cad'; d.style.color = '#fff'; };
                    d.onmouseleave = function () { d.style.background = 'none'; d.style.color = '#333'; };
                    d.onclick = function (e) {
                        e.stopPropagation();
                        closeMenu();
                        if (!chart.isDisposed()) { it[1](); }
                    };
                } else {
                    d.style.cssText = 'margin:4px 0;border:0;border-top:1px solid #ccc';
                }
                menu.appendChild(d);
            });
            (document.fullscreenElement || document.body).appendChild(menu);
            var b = btn.getBoundingClientRect();
            menu.style.left = Math.max(0, Math.min(b.right - menu.offsetWidth, global.innerWidth - menu.offsetWidth)) + 'px';
            menu.style.top = Math.max(0, Math.min(b.bottom + 2, global.innerHeight - menu.offsetHeight)) + 'px';
            document.addEventListener('mousedown', outside, true);
        }
        S.registerCreateHook(function (chart) {
            var el = chart.getDom && chart.getDom(), tb = (chart.getOption().toolbox || [])[0];
            if (!el || !el.querySelectorAll) { return; }
            [].slice.call(el.querySelectorAll('.snap-export-btn')).forEach(function (b) { b.parentNode.removeChild(b); });
            if (!tb || !tb.snapHcExport) { return; }
            var btn = document.createElement('div');
            btn.className = 'snap-export-btn';
            btn.title = 'Chart context menu';
            btn.style.cssText = 'position:absolute;top:10px;right:10px;width:24px;height:22px;z-index:5;cursor:pointer';
            btn.innerHTML = '<svg width="24" height="22" style="display:block"><path d="M5 6.5H19M5 11.5H19M5 16.5H19" stroke="#666" stroke-width="3" stroke-linecap="round" fill="none"/></svg>';
            ['mousedown', 'mouseup'].forEach(function (ev) { btn.addEventListener(ev, function (e) { e.stopPropagation(); }); });
            btn.onclick = function (e) {
                e.stopPropagation();
                if (menu) { closeMenu(); } else { openMenu(chart, el, btn); }
            };
            el.appendChild(btn);
        });
    })();
    // ---- slot F35 ----
    // ---- slot F36 ----
    // ---- slot F37 ----
    // ---- slot F38 ----
    // F38: two small differences of the typical time trend charts. (1) Time labels: Highcharts formats a tick with the
    // unit of the tick interval (or as a day, at midnight on an hour axis); ECharts formatted the 1st of a month as
    // "Nov '26" on a day axis. (2) Legend symbol of the 5th line series: triangle pointing down.
    (function () {
        var DAY = 86400000;
        var labelOf = function (chart, i, F) {
            var fn = function (value) {
                var m = chart.getModel().getComponent('xAxis', i), t = (m && m.get(['axisLabel', 'customValues'])) || [];
                var utc = !!chart.getOption().useUTC, step = Infinity, f, d = new Date(value);
                for (var k = 1; k < t.length; k++) { step = Math.min(step, t[k] - t[k - 1]); }
                var get = function (n) { return d[(utc ? 'getUTC' : 'get') + n](); };
                var midnight = !get('Hours') && !get('Minutes') && !get('Seconds') && !get('Milliseconds');
                if (t.length < 2) {
                    var ext = m && m.axis ? m.axis.scale.getExtent() : [0, Infinity];
                    f = ext[1] - ext[0] <= 2 ? 'millisecond' : (midnight ? 'day' : 'hour');
                } else if (step >= 360 * DAY) {
                    f = 'year';
                } else if (step >= 27 * DAY) {
                    f = 'month';
                } else if (step >= 0.9 * DAY || midnight) {
                    f = 'day';
                } else {
                    f = step >= 60000 ? 'hour' : (step >= 1000 ? 'second' : 'millisecond');
                }
                return global.echarts.time.format(value, F[f] || F.hour, utc);
            };
            fn.snapHcTime = true;
            return fn;
        };
        S.registerLayoutStep(function (chart) {
            var patch = [], any = false;
            (chart.getOption().xAxis || []).forEach(function (a, i) {
                var f = a && a.axisLabel && a.axisLabel.formatter;
                var hit = a && a.type === 'time' && a.snapHc && f && typeof f === 'object' && f.day && f.hour;
                any = any || !!hit;
                patch.push(hit ? {axisLabel: {formatter: labelOf(chart, i, f)}} : {});
            });
            if (any) { chart.setOption({xAxis: patch}); }
        });
        var icons = function (chart) {  // runs after the F4 step
            var opt = chart.getOption(), lg = (opt.legend || [])[0], down = {}, any = false;
            (opt.series || []).forEach(function (s) {
                var m = s && s.snapHcMarker;
                if (m && m.kind === 'line' && s.symbol === 'triangle' && s.symbolRotate === 180) { down[s.name] = true; }
            });
            var data = ((lg && lg.data) || []).map(function (d) {
                if (d && down[d.name] && d.icon === 'triangle') {
                    any = true;
                    return Object.assign({}, d, {icon: 'path://M0,0L8,0L4,8Z'});
                }
                return d;
            });
            if (any) { chart.setOption({legend: {data: data}}); }
        };
        var last = false;
        S.registerCreateHook(function () {
            if (!last) { last = true; S.registerLayoutStep(icons); }
        });
    })();
    // ---- slot F39 ----
    // ---- slot F40 ----
    // F40: mouse over the plot dims the other series (opacity 0.2), like Highcharts (Pointer.applyInactiveState). The active
    // series is the one of the hover point: line = nearest point (each series' nearest in x, then the nearest in x and
    // y), anywhere in the plot; bar = the bar under the mouse, kept until the mouse leaves the plot; pie = the slice
    // under the mouse; radar = nearest vertex. The one-point tooltip (F5) shows that same point, without axis line.
    (function () {
        var OP = 0.2;
        var shown = function (chart, name) {
            var lg = (chart.getOption().legend || [])[0];
            return !(lg && lg.selected && lg.selected[name] === false);
        };
        var rectOf = function (el) {
            var r = el.getBoundingRect().clone(), m = el.getComputedTransform();
            if (m) { r.applyTransform(m); }
            return r;
        };
        var logical = function (sm, k) {
            var data = sm.getData(), raw = (sm.get('data') || [])[data.getRawIndex(k)];
            return (raw && raw.snapSeriesName) || sm.name;
        };
        var flatPoints = function (sm) {
            var data = sm.getData(), f = data.getLayout('points');
            return f && f.length >= data.count() * 2 ? f : null;
        };
        var pickCartesian = function (chart, x, y) {
            var best = null, bar = null, hasBar = false;
            chart.getModel().eachSeries(function (sm) {
                if (!shown(chart, sm.name)) { return; }
                var data = sm.getData(), k;
                if (sm.subType === 'bar') {
                    hasBar = true;
                    for (k = 0; k < data.count(); k++) {
                        var el = data.getItemGraphicEl(k);
                        if (el && rectOf(el).contain(x, y)) { bar = {si: sm.seriesIndex, di: k, name: logical(sm, k), kind: 'bar'}; }
                    }
                } else if (sm.subType === 'line') {
                    var f = flatPoints(sm), own = null;
                    for (k = 0; f && k < data.count(); k++) {
                        if (isNaN(f[2 * k]) || isNaN(f[2 * k + 1])) { continue; }
                        var dx = Math.abs(f[2 * k] - x), d = Math.sqrt(dx * dx + Math.pow(f[2 * k + 1] - y, 2));
                        if (!own || dx < own.dx) { own = {si: sm.seriesIndex, di: k, name: sm.name, dx: dx, d: d, kind: 'line'}; }
                    }
                    if (own && (!best || own.d <= best.d)) { best = own; }
                }
            });
            return bar || best || (hasBar ? 'keep' : null);
        };
        var pickRadar = function (chart, x, y) {
            var rm = chart.getModel().getComponent('radar', 0), cs = rm && rm.coordinateSystem, best = null;
            if (!cs || Math.sqrt(Math.pow(x - cs.cx, 2) + Math.pow(y - cs.cy, 2)) > cs.r) { return null; }
            chart.getModel().eachSeriesByType('radar', function (sm) {
                var data = sm.getData();
                for (var k = 0; k < data.count(); k++) {
                    var n = data.getName(k);
                    if (!shown(chart, n)) { continue; }
                    (data.getItemLayout(k) || []).forEach(function (p) {
                        var d = p && Math.sqrt(Math.pow(p[0] - x, 2) + Math.pow(p[1] - y, 2));
                        if (p && !isNaN(d) && (!best || d <= best.d)) {
                            best = {si: sm.seriesIndex, di: k, name: logical(sm, k) === sm.name ? n : logical(sm, k), d: d, kind: 'radar'};
                        }
                    });
                }
            });
            return best;
        };
        var pickPie = function (chart, x, y) {
            var hit = null;
            chart.getModel().eachSeriesByType('pie', function (sm) {
                var data = sm.getData();
                for (var k = 0; k < data.count() && !hit; k++) {
                    var el = data.getItemGraphicEl(k);
                    if (el && el.contain && el.contain(x, y)) { hit = {si: sm.seriesIndex, di: k, name: data.getName(k), kind: 'pie'}; }
                }
            });
            return hit;
        };
        // also in the normal state that ECharts saved when it highlighted the element (it puts it back later)
        var put = function (p, key, value) {
            p.setStyle(key, value);
            if (p._normalState && p._normalState.style) { p._normalState.style[key] = value; }
        };
        var opacity = function (el, on) {
            [el, el && el.getTextContent && el.getTextContent(), el && el.getTextGuideLine && el.getTextGuideLine()].forEach(function (p) {
                if (!p || !p.style) { return; }
                if (on && p.__snapOp === undefined) {
                    p.__snapOp = p.style.opacity === undefined || p.style.opacity === null ? 1 : p.style.opacity;
                }
                if (p.__snapOp === undefined) { return; }
                put(p, 'opacity', on ? p.__snapOp * OP : p.__snapOp);
                if (!on) { p.__snapOp = undefined; }
            });
        };
        // every series except the one called name (null: all back)
        var dimSeries = function (chart, name) {
            chart.getModel().eachSeries(function (sm) {
                if (sm.subType === 'pie') { return; }
                var view = chart.getViewOfSeriesModel(sm), data = sm.getData(), raw = sm.get('data') || [];
                if (!view || !view.group) { return; }
                if (sm.subType !== 'radar' && !raw.some(function (d) { return d && d.snapSeriesName !== undefined; })) {
                    view.group.traverse(function (p) { opacity(p, name !== null && sm.name !== name); });
                    return;
                }
                for (var k = 0; k < data.count(); k++) {
                    var el = data.getItemGraphicEl(k), item = raw[data.getRawIndex(k)];
                    var off = name !== null && ((item && item.snapSeriesName) || data.getName(k)) !== name;
                    opacity(el, off);
                    if (el && el.traverse) { el.traverse(function (p) { opacity(p, off); }); }
                }
            });
        };
        var dimPie = function (chart, q) {
            chart.getModel().eachSeriesByType('pie', function (sm) {
                var data = sm.getData();
                for (var k = 0; k < data.count(); k++) {
                    var el = data.getItemGraphicEl(k);
                    if (el) { opacity(el, !!q && !(sm.seriesIndex === q.si && k === q.di)); }
                }
            });
        };
        // inactive lines 1 px wide where the Highcharts options say so (states.inactive.lineWidth): series.snapHcInactiveWidth
        var thin = function (chart, q) {
            chart.getModel().eachSeries(function (sm) {
                var w = sm.get('snapHcInactiveWidth'), view = w && chart.getViewOfSeriesModel(sm);
                if (!view || !view.group) { return; }
                view.group.traverse(function (p) {
                    if (p.type !== 'ec-polyline' && p.type !== 'polyline') { return; }
                    if (q && sm.name !== q.name) {
                        if (p.__snapLw === undefined) { p.__snapLw = p.style.lineWidth; }
                        put(p, 'lineWidth', w);
                    } else if (p.__snapLw !== undefined) {
                        put(p, 'lineWidth', p.__snapLw);
                        p.__snapLw = undefined;
                    }
                });
            });
        };
        var dim = function (chart, q) {
            if (q && q.kind === 'pie') {
                dimPie(chart, q);
            } else {
                dimPie(chart, null);
                dimSeries(chart, q ? q.name : null);
            }
            thin(chart, q);
        };
        var pick = function (chart, x, y) {
            var o = chart.getOption(), type = ((o.series || [])[0] || {}).type;
            if (type === 'pie') { return pickPie(chart, x, y); }
            if (type === 'radar') { return pickRadar(chart, x, y); }
            if (!(o.grid && o.grid.length) || !(type === 'line' || type === 'bar') || !chart.containPixel({gridIndex: 0}, [x, y])) { return null; }
            return pickCartesian(chart, x, y);
        };
        S._hoverPick = pick;  // read by the offline test
        S.registerCreateHook(function (chart) {
            var zr = chart.getZr(), cur = null;
            // ECharts' own highlight of every series at the axis value is off (below): highlight only the hover point,
            // where the series has a hover state
            var mark = function (q, type) {
                var tt = (chart.getOption().tooltip || [])[0], sm = q && q.kind === 'line' && tt && tt.snapHcNearest && chart.getModel().getSeriesByIndex(q.si);
                if (sm && !sm.get(['emphasis', 'disabled'])) { chart.dispatchAction({type: type, seriesIndex: q.si, dataIndex: q.di}); }
            };
            var clear = function () {
                if (cur && !chart.isDisposed()) { mark(cur, 'downplay'); dim(chart, null); }
                cur = null;
                chart.__snapHover = null;
            };
            zr.on('mousemove', function (e) {
                if (chart.isDisposed()) { return; }
                if (S.legendItemAt && S.legendItemAt(chart, e.offsetX, e.offsetY)) {  // F33 is in charge
                    if (cur) { mark(cur, 'downplay'); thin(chart, null); dimPie(chart, null); }
                    cur = null;
                    chart.__snapHover = null;
                    return;
                }
                var q = pick(chart, e.offsetX, e.offsetY);
                if (q === 'keep') { return; }
                if (!q) { clear(); return; }
                chart.__snapHover = q;
                var moved = !cur || cur.si !== q.si || cur.di !== q.di;
                if (moved) { mark(cur, 'downplay'); }
                if (!cur || cur.name !== q.name || cur.kind !== q.kind || (q.kind === 'pie' && (cur.si !== q.si || cur.di !== q.di))) { dim(chart, q); }
                if (moved) { mark(q, 'highlight'); }
                cur = q;
                var tm = moved && q.kind === 'line' && chart.getModel().getComponent('tooltip', 0);
                var tv = tm && tm.get('snapHcNearest') && chart.getViewOfComponentModel(tm);
                if (tv) {  // ECharts does not rebuild the text while the axis value is the same
                    tv._lastDataByCoordSys = null;
                    chart.dispatchAction({type: 'showTip', x: e.offsetX, y: e.offsetY});
                }
            });
            zr.on('globalout', clear);
            chart.on('legendselectchanged', function () { cur = null; chart.__snapHover = null; dim(chart, null); });
        });
        // the one-point tooltip shows the hover point; no axis line (Highcharts has no crosshair here)
        if (typeof hcNearestParams === 'function') {
            var nearest = hcNearestParams;
            hcNearestParams = function (chart, params, mouse) {
                var q = chart.__snapHover;
                if (!q || q.kind !== 'line' || !params || !params.length) { return nearest(chart, params, mouse); }
                var same = params.filter(function (p) { return p.seriesIndex === q.si && p.dataIndex === q.di; });
                if (same.length) { return same; }
                var sm = chart.getModel().getSeriesByIndex(q.si), data = sm && sm.getData();
                return data && q.di < data.count() ? [sm.getDataParams(q.di)] : nearest(chart, params, mouse);
            };
        }
        S.registerLayoutStep(function (chart) {
            var tt = (chart.getOption().tooltip || [])[0];
            if (tt && tt.snapHcNearest && !(tt.axisPointer && tt.axisPointer.type === 'none')) {
                var n = (chart.getOption().xAxis || []).length, xs = [];
                for (var i = 0; i < n; i++) { xs.push({axisPointer: {triggerEmphasis: false}}); }
                chart.setOption({tooltip: {axisPointer: {type: 'none'}}, xAxis: xs});
            }
        });
    })();

    // ---- slot F41 ----
    // F41: tooltip box and place like Highcharts 9.1.2 (Tooltip.getPosition / updatePosition): above the hover point with an
    // arrow, below when there is no room, beside for horizontal bars; pie: near the mouse, no arrow; gauges: centre of the dial. Border in the colour
    // of the point. tooltip.snapHcTip: {gradient, follow, positioner}.
    (function () {
        var gridRect = function (chart) {
            var g = chart.getModel().getComponent('grid', 0), r = g && g.coordinateSystem && g.coordinateSystem.getRect();
            return r || {x: 10, y: 10, width: chart.getWidth() - 20, height: chart.getHeight() - 20};
        };
        var radarVertex = function (chart, pts, m) {  // same rule as the text: the axis nearest in angle
            var rm = chart.getModel().getComponent('radar', 0), cs = rm && rm.coordinateSystem, best = null;
            if (!cs) { return null; }
            var a = Math.atan2(-(m[1] - cs.cy), m[0] - cs.cx);
            cs.getIndicatorAxes().forEach(function (ax, i) {
                var d = Math.abs(((a - ax.angle) % (2 * Math.PI) + 3 * Math.PI) % (2 * Math.PI) - Math.PI);
                if (pts[i] && (!best || d < best.d)) { best = {d: d, p: pts[i]}; }
            });
            return best && best.p;
        };
        // {x, y, h, inverted, negative, dist, follow}: where Highcharts anchors the tooltip of this point
        var anchorOf = function (chart, mouse, p, opt) {
            var sm = p && chart.getModel().getSeriesByIndex(p.seriesIndex), data = sm && sm.getData(), k = p && p.dataIndex, l, v;
            var out = {x: mouse[0], y: mouse[1], h: 0, inverted: false, negative: false, dist: 16, follow: true};
            if (!data || k === undefined || k === null || k < 0) { return out; }
            if (opt.follow) { out.inverted = sm.subType === 'bar' && sm.getBaseAxis().dim === 'y'; return out; }
            if (sm.subType === 'line') {
                l = data.getLayout('points');
                l = l && !isNaN(l[2 * k]) ? [l[2 * k], l[2 * k + 1]] : null;
                v = data.get(data.mapDimension('y'), k);
            } else if (sm.subType === 'bar') {
                var r = data.getItemLayout(k);
                out.inverted = sm.getBaseAxis().dim === 'y';
                out.dist = 6;
                if (r) {
                    l = out.inverted ? [r.x + r.width, r.y + r.height / 2] : [r.x + r.width / 2, r.y + r.height];
                    out.h = out.inverted ? Math.abs(r.width) : 0;
                }
                v = data.get(data.mapDimension(out.inverted ? 'x' : 'y'), k);
            } else if (sm.subType === 'gauge') {  // the centre of the dial
                l = (sm.get('center') || []).map(function (c, i) {
                    return typeof c === 'string' ? parseFloat(c) / 100 * (i ? chart.getHeight() : chart.getWidth()) : c;
                });
            } else if (sm.subType === 'radar') {
                l = radarVertex(chart, data.getItemLayout(k) || [], mouse);
            }
            if (!l || isNaN(l[0]) || isNaN(l[1])) { return out; }
            var g = gridRect(chart), cl = function (n, a, b) { return Math.min(Math.max(n, a), b); };
            if (sm.subType === 'bar') { l = out.inverted ? [cl(l[0], g.x, g.x + g.width), l[1]] : [l[0], cl(l[1], g.y, g.y + g.height)]; }
            out.x = Math.round(l[0]);
            out.y = Math.round(l[1]);
            out.negative = typeof v === 'number' && v < 0;
            out.follow = false;
            return out;
        };
        var place = function (a, w, h, W, H, g) {  // Highcharts getPosition
            var ret = {}, far = !a.follow && (!a.inverted === a.negative), swapped = false, D = a.dist;
            var y = ['y', H, h, a.y, g.y, g.y + g.height], x = ['x', W, w, a.x, g.x, g.x + g.width], first = y, second = x, t;
            var one = function (dim, outer, inner, pt, min, max) {
                var left = inner < pt - D, right = pt + D + inner < outer, al = pt - D - inner, ar = pt + D, hh = a.inverted ? a.h : 0;
                if (far && right) { ret[dim] = ar; }
                else if (!far && left) { ret[dim] = al; }
                else if (left) { ret[dim] = Math.min(max - inner, al - hh < 0 ? al : al - hh); }
                else if (right) { ret[dim] = Math.max(min, ar + hh + inner > outer ? ar : ar + hh); }
                else { return false; }
            };
            var two = function (dim, outer, inner, pt) {
                if (pt < D || pt > outer - D) { return false; }
                ret[dim] = pt < inner / 2 ? 1 : pt > outer - inner / 2 ? outer - inner - 2 : pt - inner / 2;
            };
            var swap = function () { t = first; first = second; second = t; };
            var run = function () {
                if (one.apply(null, first) !== false) {
                    if (two.apply(null, second) === false && !swapped) { swap(); swapped = true; run(); }
                } else if (!swapped) { swap(); swapped = true; run(); }
                else { ret.x = ret.y = 0; }
            };
            if (a.inverted) { swap(); }
            run();
            return {x: Math.round(ret.x || 0), y: Math.round(ret.y || 0)};
        };
        S._tipPlace = place;  // read by the offline test
        var shade = function (grad, at) {  // box colour at a height (gradient white -> #E0E0E0 over 60 px)
            var c = Math.round(255 - 31 * Math.min(1, Math.max(0, at / 60)));
            return grad ? 'rgb(' + c + ',' + c + ',' + c + ')' : '#f7f7f7';
        };
        var arrow = function (dom, pos, a, w, h, grad, color) {  // Highcharts callout: 12 x 6 px
            var ax = a.x - pos.x, ay = a.y - pos.y, side = null, safe = 9;
            if (ax >= w) { side = ay > safe && ay < h - safe ? 'right' : null; }
            else if (ax <= 0) { side = ay > safe && ay < h - safe ? 'left' : null; }
            else if (ax > safe && ax < w - safe) { side = ay > h ? 'bottom' : ay < 0 ? 'top' : null; }
            if (!side || a.follow) { return; }
            var vert = side === 'top' || side === 'bottom', d = document.createElement('div');
            var path = {bottom: 'M0,0.5L6,6.5L12,0.5', top: 'M0,6.5L6,0.5L12,6.5', right: 'M0.5,0L6.5,6L0.5,12', left: 'M6.5,0L0.5,6L6.5,12'}[side];
            var fill = shade(grad, side === 'top' ? 0 : side === 'bottom' ? h : ay);
            d.className = 'snapTipArrow';
            // absolute children start inside the 1 px border
            d.style.cssText = 'position:absolute;line-height:0;pointer-events:none;' + (vert
                ? 'left:' + (ax - 7) + 'px;top:' + (side === 'bottom' ? h - 2 : -7) + 'px;'
                : 'top:' + (ay - 7) + 'px;left:' + (side === 'right' ? w - 2 : -7) + 'px;');
            d.innerHTML = '<svg width="' + (vert ? 12 : 7) + '" height="' + (vert ? 7 : 12) + '" style="display:block;overflow:visible">' +
                '<path d="' + path + '" fill="' + fill + '" stroke="' + color + '" stroke-width="1"></path></svg>';
            dom.appendChild(d);
        };
        var position = function (chart) {
            return function (point, params, dom, rect, size) {
                var tt = (chart.getOption().tooltip || [])[0] || {}, o = tt.snapHcTip || {}, list = [].concat(params || []), mouse = chart.__snapTipMouse || point;
                if (tt.snapHcNearest && typeof hcNearestParams === 'function') { list = hcNearestParams(chart, list, mouse); }
                var p = list[0] || {}, color = o.color ? o.color : typeof p.color === 'string' ? p.color : '#666666';
                var a = anchorOf(chart, mouse, p, o), g = gridRect(chart);
                if (dom && dom.style) {
                    var old = dom.querySelector && dom.querySelector('.snapTipArrow');
                    if (old) { dom.removeChild(old); }
                    dom.style.borderColor = color;
                    var head = dom.firstElementChild;  // Highcharts: 13 px line for the 10 px header
                    if (head && head.style && head.style.fontSize === '10px') { dom.style.paddingTop = '5px'; }
                }
                var w = (dom && dom.offsetWidth) || size.contentSize[0], h = (dom && dom.offsetHeight) || size.contentSize[1];
                var pos = o.positioner ? o.positioner(w, h, {plotX: a.x - g.x, plotY: a.y - g.y}) : place(a, w, h, size.viewSize[0], size.viewSize[1], g);
                if (dom && dom.appendChild && !o.positioner) { arrow(dom, pos, a, w, h, !!o.gradient, color); }
                return [pos.x, pos.y];
            };
        };
        S.registerCreateHook(function (chart) {
            chart.getZr().on('mousemove', function (e) { chart.__snapTipMouse = [e.offsetX, e.offsetY]; });
        });
        S.registerLayoutStep(function (chart) {
            var opt = chart.getOption(), tt = (opt.tooltip || [])[0], t0 = ((opt.series || [])[0] || {}).type;
            if (!tt || tt.position && tt.position.__snapTip || ['line', 'bar', 'pie', 'radar', 'gauge'].indexOf(t0) < 0) { return; }
            var grad = !!(tt.snapHcTip && tt.snapHcTip.gradient), fn = position(chart);
            fn.__snapTip = true;
            chart.setOption({tooltip: {
                position: fn, padding: 7, borderWidth: 1, borderRadius: 3, hideDelay: 500, transitionDuration: 0.2,
                backgroundColor: grad ? '#FFFFFF' : 'rgba(247,247,247,0.85)',
                textStyle: Object.assign({fontSize: 12, lineHeight: 15}, grad ? {fontFamily: 'Montserrat, sans-serif', color: '#000000'} : {color: '#333333', fontFamily: t0 === 'pie' || (tt.snapHcTip && tt.snapHcTip.hcFont) ? '"Lucida Grande", "Lucida Sans Unicode", Arial, Helvetica, sans-serif' : undefined}),
                extraCssText: 'width:max-content;max-width:' + Math.max(60, chart.getWidth() - 20) + 'px;white-space:normal;box-sizing:border-box;' +
                    'box-shadow:1px 1px 2px rgba(0,0,0,0.3);' +
                    (grad ? 'background:linear-gradient(to bottom,#FFFFFF 0px,#E0E0E0 60px);text-shadow:1px 1px 1px rgba(0,0,0,0.15);' : '')
            }});
        });
    })();
    // ---- slot F42 ----
    // F42: radar tooltip anywhere in the plot (Highcharts: nearest vertex); ECharts shows it only on the polygon.
    // LineSeries and TimeTrend: widget steps (trigger 'axis' + snapHcNearest).
    S.registerCreateHook(function (chart) {
        var on = false;
        chart.getZr().on('mousemove', function (e) {
            if (chart.isDisposed()) { return; }
            var q = chart.__snapHover;
            if (q && q.kind === 'radar') {
                on = true;
                chart.dispatchAction({type: 'showTip', seriesIndex: q.si, dataIndex: q.di});
            } else if (on) {
                on = false;
                chart.dispatchAction({type: 'hideTip'});
            }
        });
    });
    // ---- slot F43 ----
    // F43: hover look like Highcharts: point = marker radius + 2 with a 1 px white edge and a 10 px halo (opacity 0.25), the
    // line keeps its colour; pie = slice brightened by 0.1 with a 10 px halo ring, not enlarged; bar = brightened by 0.1.
    (function () {
        var brighten = function (c) {
            var m = /^#([0-9a-f]{6})$/i.exec(c) || /^#([0-9a-f]{3})$/i.exec(c), a = null, r;
            if (m) {
                a = m[1].length === 3 ? m[1].split('').map(function (h) { return parseInt(h + h, 16); })
                    : [0, 2, 4].map(function (i) { return parseInt(m[1].substr(i, 2), 16); });
            } else if ((r = /^rgba?\(([^)]+)\)/i.exec(c))) {
                a = r[1].split(',').map(parseFloat);
            }
            if (!a || a.some(isNaN)) { return null; }
            var b = a.slice(0, 3).map(function (v) { return Math.max(0, Math.min(255, v + 25)); });
            return 'rgba(' + b.join(',') + ',' + (a.length > 3 ? a[3] : 1) + ')';
        };
        S.registerCreateHook(function (chart) {
            var zr = chart.getZr(), halo = null, at = null, G = global.echarts && global.echarts.graphic;
            var lit = null;  // bar / slice highlighted here: ECharts does not highlight again the element it was on when the mouse left
            var unlit = function () {
                if (lit && !chart.isDisposed()) { chart.dispatchAction({type: 'downplay', seriesIndex: lit.si, dataIndex: lit.di}); }
                lit = null;
            };
            var drop = function () { if (halo) { zr.remove(halo); halo = null; } at = null; unlit(); };
            var draw = function (q) {
                var sm = chart.getModel().getSeriesByIndex(q.si), data = sm && sm.getData(), el = data && data.getItemGraphicEl(q.di), shape = null, style;
                if (!data || q.di >= data.count()) { return; }
                style = data.getItemVisual(q.di, 'style') || {};
                if ((q.kind === 'pie' || q.kind === 'bar') && el && typeof style.fill === 'string' && !sm.get(['emphasis', 'disabled'])) {
                    var b = brighten(style.fill), st = el.ensureState('emphasis');
                    if (b) { st.style = Object.assign({}, st.style, {fill: b}); }
                    unlit();
                    lit = {si: q.si, di: q.di};
                    chart.dispatchAction({type: 'highlight', seriesIndex: q.si, dataIndex: q.di});
                }
                if (q.kind === 'pie' && !sm.get(['emphasis', 'disabled'])) {
                    var l = data.getItemLayout(q.di);
                    if (l && l.r > 0) {
                        shape = new G.Sector({shape: {cx: l.cx, cy: l.cy, r0: l.r - 1, r: l.r + 10, startAngle: l.startAngle, endAngle: l.endAngle, clockwise: l.clockwise}});
                    }
                } else if (q.kind === 'line' && !sm.get(['emphasis', 'disabled'])) {
                    var f = data.getLayout('points');
                    if (f && !isNaN(f[2 * q.di]) && !isNaN(f[2 * q.di + 1])) {
                        shape = new G.Circle({shape: {cx: Math.floor(f[2 * q.di]), cy: f[2 * q.di + 1], r: 10}});
                    }
                }
                if (!shape) { return; }
                shape.attr({silent: true, z: sm.get('z') || 2, zlevel: sm.get('zlevel') || 0, z2: q.kind === 'pie' ? 5 : 50});
                shape.setStyle({fill: style.fill || style.stroke, opacity: 0.25});
                halo = shape;
                zr.add(halo);
            };
            zr.on('mousemove', function () {
                if (chart.isDisposed()) { return; }
                var q = chart.__snapHover, id = q && (q.kind + '/' + q.si + '/' + q.di);
                if (id === at) { return; }
                drop();
                if (q) { at = id; draw(q); }
            });
            zr.on('globalout', drop);
            chart.on('legendselectchanged', drop);
            chart.on('datazoom', drop);
            chart.on('restore', drop);
            chart.on('finished', function () {  // new data while hovering: the halo may be in the wrong place
                var q = chart.__snapHover;
                if (halo && q) { zr.remove(halo); halo = null; draw(q); } else if (halo) { drop(); }
            });
        });
        S.registerLayoutStep(function (chart) {
            var list = chart.getOption().series || [], changed = false;
            var patch = list.map(function (s, i) {
                var e = s.emphasis || {}, sm = chart.getModel().getSeriesByIndex(i), v = sm && sm.getData().getVisual('style'), col = (v && (v.stroke || v.fill)) || '';
                if (s.snapHalo === col || e.disabled || (s.type !== 'line' && s.type !== 'pie')) { return {}; }
                changed = true;
                if (s.type === 'pie') { return {snapHalo: col, emphasis: {scale: false}}; }
                var em = {scale: 1.5, itemStyle: {color: 'inherit', borderColor: '#ffffff', borderWidth: 1}, areaStyle: {color: 'inherit'}};
                if (typeof col === 'string' && col && s.lineStyle && s.lineStyle.color) { em.lineStyle = {color: s.lineStyle.color, width: (+s.lineStyle.width || 2) + 1}; }
                return {snapHalo: col, emphasis: em};
            });
            if (changed) { chart.setOption({series: patch}); }
        });
    })();
    // ---- slot F44 ----
    // F44: Speedometer texts like Highcharts: scale labels centred on the circle of radius - 20 px (ECharts aligns them left
    // / right of it), unit with its baseline half a radius above the centre, value 28 px below it. series.snapHcSpeedo.
    S.registerLayoutStep(function (chart) {
        var list = chart.getOption().series || [], i = list.findIndex(function (s) { return s.snapHcSpeedo; }), s = list[i];
        var m = s && s.snapHcPane, pw = chart.getWidth() - 20, ph = chart.getHeight() - 25;  // pane as in F10 (it runs later)
        if (!m || !(pw > 0) || !(ph > 0)) { return; }
        var R = hcPick(m.size, 1) * Math.min(pw, ph) / 2, cx = 10 + pw / 2, cy = 10 + hcPick(m.cy, 0.5) * ph, lab = s.axisLabel || {}, n = s.splitNumber, kids = [];
        var font = (lab.fontSize || 11) + 'px ' + (lab.fontFamily || 'Verdana, sans-serif');
        var shadowColor = lab.textShadowColor || 'rgba(0,0,0,0.2)';
        var key = [R, cx, cy, n, s.min, s.max, lab.color, (s.title || {}).color, font, shadowColor].join();
        if (chart.__snapSpeedo === key && lab.show === false) { return; }
        chart.__snapSpeedo = key;
        for (var k = 0; k <= n; k++) {
            var text = lab.formatter(s.min + (s.max - s.min) * k / n), a = (225 - 270 * k / n) * Math.PI / 180;
            kids.push({type: 'text', id: 'snapHcSpeedoLabel' + k, silent: true, z: 4, x: cx + (R - 20) * Math.cos(a), y: cy - (R - 20) * Math.sin(a) + 1,
                style: {text: text, fill: lab.color, font: font, align: 'center', verticalAlign: 'middle',
                    textShadowColor: shadowColor, textShadowBlur: 1, textShadowOffsetX: 1, textShadowOffsetY: 1}});
        }
        for (var j = n + 1; j <= (chart.__snapSpeedoN || 0); j++) { kids.push({id: 'snapHcSpeedoLabel' + j, $action: 'remove'}); }
        chart.__snapSpeedoN = n;
        var patch = list.map(function () { return {}; });
        patch[i] = {axisLabel: {show: false}, title: {offsetCenter: [0, -R / 2 - 4]}, detail: {offsetCenter: [0, 28]}};
        chart.setOption({series: patch, graphic: kids});
    });
    // ---- slot F45 ----
    // ---- slot F46 ----
    // ---- slot F47 ----
    // F47: the last label of a horizontal axis stays inside the chart like Highcharts (right edge = chart width - 10 px);
    // ECharts centred it on its tick and the canvas cut it ("09:0C").
    var lastLabel = function (chart) {
        if (chart.isDisposed()) { return; }
        var opt = chart.getOption(), W = chart.getWidth(), patch = [], changed = false;
        (opt.xAxis || []).forEach(function (x, i) {
            patch.push({});
            var cm = chart.getModel().getComponent('xAxis', i), axis = cm && cm.axis, al = x.axisLabel || {};
            if (!axis || !axis.getViewLabels || axis.type === 'category' || al.show === false || al.rotate || x.position === 'top') { return; }
            var labs = axis.getViewLabels(), last = labs[labs.length - 1], want = null;
            if (last && last.tick && last.formattedLabel) {
                var at = axis.toGlobalCoord(axis.dataToCoord(last.tick.value));
                var font = (al.fontWeight || 'normal') + ' ' + (al.fontSize || 12) + 'px ' + (al.fontFamily || 'sans-serif');
                var h = global.echarts.format.getTextRect(last.formattedLabel, font).width / 2;
                want = h > 0 && at + h / 2 > W - 10 ? 'right' : null;
            }
            if ((al.alignMaxLabel || null) !== want) { patch[i] = {axisLabel: {alignMaxLabel: want}}; changed = true; }
        });
        if (changed) { chart.setOption({xAxis: patch}); }
    };
    S.registerLayoutStep(function (chart) { if (typeof setTimeout === 'function') { setTimeout(function () { lastLabel(chart); }, 0); } });  // after the other steps (ticks, plot area)
    // ---- slot F48 ----
    // ---- slot F49 ----
    // F49: horizontal legend placed like Highcharts: item = text + 34 px, symbol centre 7.5 px (line marker 7 px) before the
    // text, rows limited to chart width - 36 px, equal columns when the legend wraps, box centred without the trailing gap.
    // Applies to the F14 legends (textStyle.padding [0, 24, 0, 0] or the one set here).
    var legendStep = function (chart) {
        if (chart.__snapF49) { return; }
        var opt = chart.getOption(), lg = opt.legend && opt.legend[0], G = global.echarts && global.echarts.format;
        var ts = lg && lg.textStyle, pad = ts && ts.padding;
        if (!lg || !lg.snapWrap || lg.show === false || lg.type !== 'plain' || lg.orient === 'vertical' || !G || !Array.isArray(pad)) { return; }
        if (!lg.snapHcLegend && pad[1] !== 24) { return; }
        var W = chart.getWidth(), icon = parseFloat(lg.itemWidth) || 12, centre = icon <= 8 ? 7 : 7.5, max = W - 36;
        var data = (lg.data && lg.data.length ? lg.data : (opt.series || []).map(function (s) { return s.name; }));
        var font = (ts.fontWeight || 'normal') + ' ' + (ts.fontSize || 12) + 'px ' + (ts.fontFamily || 'sans-serif');
        var width = data.map(function (d) {
            var n = d && typeof d === 'object' ? d.name : d, f = lg.formatter;
            return G.getTextRect(String(typeof f === 'function' ? f(n) : n), font).width + 34;
        });
        if (!width.length) { return; }
        var total = width.reduce(function (a, b) { return a + b; }, 0), big = Math.max.apply(null, width), wrap = total > max;
        var x = 0, row = 0;
        width.forEach(function (w) {
            var use = wrap ? big : w;
            if (x && x + use > max) { x = 0; }
            x += use;
            row = Math.max(row, x);
        });
        var left = centre - icon / 2 - 5, right = 34 - icon - 5 - left;
        var want = {left: Math.round((W / 2 - (row - 8) / 2 + 10.5 - icon / 2 - 5) * 10) / 10, bottom: 15, width: Math.round(max),
            snapHcLegend: true, textStyle: {padding: [0, right, 0, left]}};
        want.data = data.map(function (d, i) {
            var o = d && typeof d === 'object' ? Object.assign({}, d) : {name: d};
            o.textStyle = Object.assign({}, o.textStyle, {padding: [0, right + (wrap ? big - width[i] : 0), 0, left]});
            return o;
        });
        var key = JSON.stringify([want.left, want.width, right, left, wrap ? width : 0]);
        var done = lg.snapHcLegend && lg.left === want.left && lg.width === want.width && (data[0] || {}).textStyle;
        if (done && chart.__snapF49key === key) { return; }
        chart.__snapF49key = key;
        chart.setOption({legend: want});
        chart.__snapF49 = true;
        try { relayout(chart); } finally { chart.__snapF49 = false; }  // rows (F13, fitLegend) for the new widths
    };
    // last step: F4 sets the icon size after the slots up to here (a microtask runs when the adapter has loaded)
    if (typeof Promise === 'function') { Promise.resolve().then(function () { S.registerLayoutStep(legendStep); }); } else { S.registerLayoutStep(legendStep); }
    // ---- slot F50 ----
    // ---- slot F1 ----
    // F1: toolbox Restore (Highcharts "Reset zoom") keeps the series hidden from the legend and the legend layout.
    // ECharts' restore action goes back to the chart's first options: every hidden series comes back and the
    // legend fit is lost (a legend on 2+ rows covers the x axis). Highcharts' Reset zoom keeps both.
    S.registerCreateHook(function (chart) {
        var selected = null;
        var keep = function (p) { selected = p.selected; };
        ['legendselectchanged', 'legendselected', 'legendunselected', 'legendselectall', 'legendinverseselect'].forEach(function (ev) {
            chart.on(ev, keep);
        });
        chart.on('restore', function () {
            setTimeout(function () {
                if (chart.isDisposed()) {
                    return;
                }
                if (selected) {
                    chart.setOption({legend: {selected: selected}});
                }
                relayout(chart);
            }, 0);
        });
    });
    // ---- slot F2 ----
    // ---- slot F3 ----
    // F3: value-axis scales like Highcharts. hcAxisScale() is a port of Highcharts 9.1.2 Axis.setTickInterval /
    // setTickPositions / trimTicks / getTickAmount / adjustTickAmount / normalizeTickInterval (linear axes):
    // padding 5%, soft threshold 0 for area/column, "nice" interval from tickPixelInterval (72 px) and the axis
    // length, min/max extended to the ticks (startOnTick/endOnTick), tick amount alignment (radar axes).
    // A widget opts in with yAxis/xAxis {snapHc: {...the Highcharts axis options...}}; the layout step below then
    // sets min/max/interval from the visible data and the real axis length (like Highcharts on every redraw).
    var hcNum = function (v) { return typeof v === 'number' && isFinite(v); };
    var hcPick = function () {
        for (var i = 0; i < arguments.length; i++) {
            if (arguments[i] !== undefined && arguments[i] !== null) {
                return arguments[i];
            }
        }
        return undefined;
    };
    var hcCF = function (n, prec) { return parseFloat(n.toPrecision(prec || 14)); };
    var hcMagnitude = function (n) { return Math.pow(10, Math.floor(Math.log(n) / Math.LN10)); };
    function hcNormalizeTickInterval(interval, magnitude, allowDecimals, hasTickAmount) {
        var normalized = interval / magnitude, ret = interval;
        var multiples = hasTickAmount ? [1, 1.2, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10] : [1, 2, 2.5, 5, 10];
        if (allowDecimals === false) {
            if (magnitude === 1) {
                multiples = multiples.filter(function (m) { return m % 1 === 0; });
            } else if (magnitude <= 0.1) {
                multiples = [1 / magnitude];
            }
        }
        for (var i = 0; i < multiples.length; i++) {
            ret = multiples[i];
            if ((hasTickAmount && ret * magnitude >= interval) ||
                (!hasTickAmount && normalized <= (multiples[i] + (multiples[i + 1] || multiples[i])) / 2)) {
                break;
            }
        }
        return hcCF(ret * magnitude, -Math.round(Math.log(0.001) / Math.LN10));
    }
    function hcLinearTicks(ti, min, max) {
        var rMin = hcCF(Math.floor(min / ti) * ti), rMax = hcCF(Math.ceil(max / ti) * ti), out = [], pos = rMin, last, prec;
        if (hcCF(rMin + ti) === rMin) {
            prec = 20;
        }
        while (pos <= rMax) {
            out.push(pos);
            pos = hcCF(pos + ti, prec);
            if (pos === last) {
                break;
            }
            last = pos;
        }
        return out;
    }
    /**
     * o: {dataMin, dataMax, len (px), min, max, tickInterval, tickAmount, startOnTick, endOnTick, minPadding,
     *     maxPadding, tickPixelInterval, threshold, softThreshold, allowDecimals, isRadial, alignToOthers}
     * returns {min, max, tickInterval, ticks} or null (no data).
     */
    function hcAxisScale(o) {
        var tpi = hcPick(o.tickPixelInterval, 72), len = o.len;
        var startOnTick = o.startOnTick !== false, endOnTick = o.endOnTick !== false;
        var minPadding = hcPick(o.minPadding, 0.05), maxPadding = hcPick(o.maxPadding, 0.05);
        var hardMin = hcNum(o.min) ? o.min : undefined, hardMax = hcNum(o.max) ? o.max : undefined;
        var threshold = hcNum(o.threshold) ? o.threshold : null, soft = o.softThreshold !== false;
        var tiOption = hcNum(o.tickInterval) && o.tickInterval > 0 ? o.tickInterval : undefined;
        var dataMin = hcNum(o.dataMin) ? o.dataMin : undefined, dataMax = hcNum(o.dataMax) ? o.dataMax : undefined;
        var log = !!o.log;  // logarithmic axis (LogarithmicAxis): min/max/padding/interval in log10 units
        if (!(len > 0)) {
            return null;
        }
        if (log) {
            threshold = null;  // a threshold <= 0 is not valid on a log axis
            soft = false;  // positiveValuesOnly -> hard threshold
        }
        // getTickAmount
        var tickAmount = o.tickAmount, finalTickAmt;
        if (tiOption === undefined && !tickAmount && len < tpi && !o.isRadial && !log && startOnTick && endOnTick) {
            tickAmount = 2;
        }
        if (!tickAmount && o.alignToOthers && !log) {
            tickAmount = Math.ceil(len / tpi) + 1;
        }
        if (tickAmount < 4) {
            finalTickAmt = tickAmount;
            tickAmount = 5;
        }
        // setTickInterval
        var thresholdMin, thresholdMax;
        if (soft && threshold !== null && dataMin !== undefined) {
            if (dataMin >= threshold) {
                thresholdMin = threshold;
                minPadding = 0;
            } else if (dataMax <= threshold) {
                thresholdMax = threshold;
                maxPadding = 0;
            }
        }
        var min = hcPick(hardMin, thresholdMin, dataMin), max = hcPick(hardMax, thresholdMax, dataMax);
        if (!hcNum(min) || !hcNum(max)) {
            return null;
        }
        if (log) {
            if (!(min > 0) || !(max > 0)) {
                return null;
            }
            min = hcCF(Math.log(min) / Math.LN10, 16);
            max = hcCF(Math.log(max) / Math.LN10, 16);
        }
        var length = max - min;
        if (length) {
            if (hardMin === undefined && minPadding) {
                min -= length * minPadding;
            }
            if (hardMax === undefined && maxPadding) {
                max += length * maxPadding;
            }
        }
        if (soft && dataMin !== undefined) {
            var t0 = threshold || 0;
            if (hardMin === undefined && min < t0 && dataMin >= t0) {
                min = t0;
            } else if (hardMax === undefined && max > t0 && dataMax <= t0) {
                max = t0;
            }
        }
        if (!o.isRadial && min > max) {
            if (hardMin !== undefined) {
                max = min;
            } else if (hardMax !== undefined) {
                min = max;
            }
        }
        var ti;
        if (min === max) {
            ti = 1;
        } else {
            ti = hcPick(tiOption, tickAmount ? (max - min) / Math.max(tickAmount - 1, 1) : undefined,
                (max - min) * tpi / Math.max(len, tpi));
        }
        if (hcNum(o.minTickInterval) && tiOption === undefined && ti < o.minTickInterval) {
            ti = o.minTickInterval;
        }
        if (tiOption === undefined && !log) {
            ti = hcNormalizeTickInterval(ti, hcMagnitude(ti), hcPick(o.allowDecimals, ti < 0.5 || tickAmount !== undefined), !!tickAmount);
        }
        // unsquish: fewer ticks when the labels do not fit (label height on a vertical axis, a 45 deg label on a
        // horizontal one when the slot is under autoRotationLimit 80 px)
        if (!tickAmount && min !== max) {
            var slot = len / ((max - min) / ti), range = Math.max(max - min, 0);
            var fs = hcPick(o.labelFontSize, 11), lh = fs < 24 ? fs + 3 : Math.round(fs * 1.2);
            var getStep = function (space) {
                var step = space / (slot || 1);
                step = step > 1 ? Math.ceil(step) : 1;
                if (step * ti > range && space !== Infinity && slot !== Infinity && range) {
                    step = Math.ceil(range / ti);
                }
                return hcCF(step * ti);
            };
            if (o.horiz) {
                if (slot < 80) {
                    ti = getStep(Math.abs(lh / Math.sin(Math.PI / 4)));
                }
            } else {
                ti = getStep(lh);
            }
        }
        // setTickPositions + trimTicks + adjustTickAmount
        var thrForAmount = hcPick(threshold, soft ? 0 : null);
        var hasData = dataMin !== undefined;
        var setTickPositions = function () {
            var single = min === max && !tickAmount && (parseInt(min, 10) === min || o.allowDecimals !== false);
            var ticks;
            if ((max - min) / ti > Math.max(2 * len, 200)) {
                ticks = [min, max];
            } else if (single) {
                ticks = [min];
            } else {
                ticks = log ? hcLogTicks(ti, min, max, len, tpi) : hcLinearTicks(ti, min, max);
            }
            if (ticks.length > len) {
                ticks = [ticks[0], ticks.pop()];
                if (ticks[0] === ticks[1]) {
                    ticks.length = 1;
                }
            }
            var rMin = ticks[0], rMax = ticks[ticks.length - 1];
            if (startOnTick && rMin !== -Infinity) {
                min = rMin;
            } else {
                while (min > ticks[0]) {
                    ticks.shift();
                }
            }
            if (endOnTick) {
                max = rMax;
            } else {
                while (max < ticks[ticks.length - 1]) {
                    ticks.pop();
                }
            }
            if (ticks.length === 0 && rMin !== undefined) {
                ticks.push((rMax + rMin) / 2);
            }
            if (single && ticks.length < 2) {
                min -= 0.5;
                max += 0.5;
            }
            // adjustTickAmount
            if (tickAmount && hasData && hcNum(min) && hcNum(max)) {
                var cur = ticks.length;
                if (cur < tickAmount) {
                    while (ticks.length < tickAmount) {
                        if (ticks.length % 2 || min === thrForAmount) {
                            ticks.push(hcCF(ticks[ticks.length - 1] + ti));
                        } else {
                            ticks.unshift(hcCF(ticks[0] - ti));
                        }
                    }
                    min = startOnTick ? ticks[0] : Math.min(min, ticks[0]);
                    max = endOnTick ? ticks[ticks.length - 1] : Math.max(max, ticks[ticks.length - 1]);
                } else if (cur > tickAmount) {
                    ti *= 2;
                    ticks = setTickPositions();
                }
                if (finalTickAmt !== undefined) {
                    var n = ticks.length, i = n;
                    while (i--) {
                        if ((finalTickAmt === 3 && i % 2 === 1) || (finalTickAmt <= 2 && i > 0 && i < n - 1)) {
                            ticks.splice(i, 1);
                        }
                    }
                    finalTickAmt = undefined;
                }
            }
            return ticks;
        };
        var ticks = setTickPositions();
        if (log) {
            var real = function (v) { return hcCF(Math.pow(10, v)); };
            return {min: real(min), max: real(max), log: true, ticks: ticks.map(real)};
        }
        return {min: min, max: max, tickInterval: ticks.length > 1 ? hcCF(ticks[1] - ticks[0]) : ti, ticks: ticks};
    }
    // port of LogarithmicAxis.getLogTickPositions (major ticks); min, max and the result in log10 units
    function hcLogTicks(interval, min, max, len, tpi) {
        var lin2log = function (v) { return Math.pow(10, v); };
        var log2lin = function (v) { return Math.log(v) / Math.LN10; };
        var positions = [];
        if (interval >= 0.5) {
            return hcLinearTicks(Math.round(interval), min, max);
        }
        if (interval >= 0.08) {
            var intermediate = interval > 0.3 ? [1, 2, 4] : interval > 0.15 ? [1, 2, 4, 6, 8] : [1, 2, 3, 4, 5, 6, 7, 8, 9];
            var lastPos, brk = false;
            for (var i = Math.floor(min); i < max + 1 && !brk; i++) {
                for (var j = 0; j < intermediate.length && !brk; j++) {
                    var pos = log2lin(lin2log(i) * intermediate[j]);
                    if (pos > min && lastPos !== undefined) {
                        positions.push(lastPos);
                    }
                    if (lastPos > max) {
                        brk = true;
                    }
                    lastPos = pos;
                }
            }
            return positions;
        }
        var realMin = lin2log(min), realMax = lin2log(max);
        var ti = (realMax - realMin) * tpi / (len || 1);
        ti = hcNormalizeTickInterval(ti, hcMagnitude(ti));
        return hcLinearTicks(ti, realMin, realMax).map(log2lin);
    }
    S.hcAxisScale = hcAxisScale;

    // visible data extent of the series drawn on axis (dim 'x'|'y', index), stacking included, after dataZoom filtering
    function hcDataExtent(chart, dim, index) {
        var ecModel = chart.getModel(), lo = Infinity, hi = -Infinity;
        ecModel.eachSeries(function (sm) {
            if (ecModel.isSeriesFiltered && ecModel.isSeriesFiltered(sm)) {
                return;
            }
            var cs = sm.coordinateSystem;
            if (!cs || cs.type !== 'cartesian2d') {
                return;
            }
            var axis = cs.getAxis(dim);
            if (!axis || axis.model.componentIndex !== index) {
                return;
            }
            var data = sm.getData();
            var d = (sm.get('stack') && data.getCalculationInfo('stackResultDimension')) || data.mapDimension(dim);
            var ext = data.getDataExtent(d);
            var other = dim === 'y' ? cs.getAxis('x') : null;
            if (other && other.scale && other.type !== 'category') {
                // Highcharts Series.getExtremes: only the points in the x range (plus the neighbours of the edge ones),
                // so after a zoom the y axis fits the visible data
                var xr = other.scale.getExtent(), xd = data.mapDimension('x'), n = data.count();
                var lo2 = Infinity, hi2 = -Infinity;
                for (var k = 0; k < n; k++) {
                    var yv = data.get(d, k), xv = data.get(xd, k);
                    var xNext = k + 1 < n ? data.get(xd, k + 1) : xv, xPrev = k > 0 ? data.get(xd, k - 1) : xv;
                    if (hcNum(yv) && (hcNum(xNext) ? xNext : xv) >= xr[0] && (hcNum(xPrev) ? xPrev : xv) <= xr[1]) {
                        lo2 = Math.min(lo2, yv);
                        hi2 = Math.max(hi2, yv);
                    }
                }
                ext = lo2 <= hi2 ? [lo2, hi2] : [NaN, NaN];
            }
            if (hcNum(ext[0]) && ext[0] < lo) {
                lo = ext[0];
            }
            if (hcNum(ext[1]) && ext[1] > hi) {
                hi = ext[1];
            }
        });
        return lo <= hi ? [lo, hi] : null;
    }
    S.hcDataExtent = hcDataExtent;

    // number of value axes of a collection that have at least one series (Highcharts Axis.alignToOthers)
    function hcAxesWithSeries(chart, coll) {
        var opt = chart.getOption(), list = opt[coll] || [], used = {};
        (opt.series || []).forEach(function (s) {
            var k = s[coll + 'Index'] || 0;
            if (list[k] && list[k].type === 'value' && list[k].snapHc) {
                used[k] = true;
            }
        });
        return Object.keys(used).length;
    }
    function hcFitAxes(chart) {
        var opt = chart.getOption(), changed = false, patch = {};
        ['xAxis', 'yAxis'].forEach(function (coll) {
            var list = opt[coll] || [], out = [];
            for (var i = 0; i < list.length; i++) {
                out.push({});
                var meta = list[i] && list[i].snapHc;
                if (!meta || (list[i].type !== 'value' && list[i].type !== 'log')) {
                    continue;
                }
                var axisModel = chart.getModel().getComponent(coll, i);
                var axis = axisModel && axisModel.axis;
                if (!axis || !axis.grid) {
                    continue;
                }
                var rect = axis.grid.getRect();
                var dim = axis.dim;
                var ext = hcDataExtent(chart, dim, i);
                var o = {};
                for (var k in meta) {
                    if (Object.prototype.hasOwnProperty.call(meta, k)) {
                        o[k] = meta[k];
                    }
                }
                o.len = axis.isHorizontal() ? rect.width : rect.height;
                o.dataMin = ext ? ext[0] : undefined;
                o.dataMax = ext ? ext[1] : undefined;
                o.log = list[i].type === 'log';
                // Highcharts chart.alignTicks: the same number of ticks on the axes of a direction that have series
                if (o.alignToOthers === undefined && !o.log) {
                    o.alignToOthers = hcAxesWithSeries(chart, coll) > 1;
                }
                var r = hcAxisScale(o);
                if (!r) {
                    continue;
                }
                if (r.log) {
                    // ECharts log axes only put ticks on powers of the base: give it the Highcharts positions
                    var cv = list[i].axisLabel && list[i].axisLabel.customValues;
                    if (list[i].min !== r.min || list[i].max !== r.max || JSON.stringify(cv || null) !== JSON.stringify(r.ticks)) {
                        out[i] = {min: r.min, max: r.max, axisLabel: {customValues: r.ticks}, axisTick: {customValues: r.ticks}};
                        changed = true;
                    }
                } else if (list[i].min !== r.min || list[i].max !== r.max || list[i].interval !== r.tickInterval) {
                    out[i] = {min: r.min, max: r.max, interval: r.tickInterval};
                    changed = true;
                }
            }
            patch[coll] = out;
        });
        if (changed) {
            chart.setOption(patch);
        }
        return changed;
    }
    S.registerLayoutStep(function (chart) {
        // a second pass when the new labels changed the plot size (Highcharts also redraws until stable)
        if (hcFitAxes(chart)) {
            hcFitAxes(chart);
        }
    });
    // an axis without visible series (all hidden from the legend) has no labels, ticks and grid lines in Highcharts
    // (hasVisibleSeries false); the axis line and title stay
    S.registerLayoutStep(function (chart) {
        var opt = chart.getOption(), sel = (opt.legend && opt.legend[0] && opt.legend[0].selected) || {};
        var store = chart.__snapHcEmpty || (chart.__snapHcEmpty = {}), patch = {}, changed = false;
        ['xAxis', 'yAxis'].forEach(function (coll) {
            var list = opt[coll] || [], out = [];
            list.forEach(function (a, i) {
                out.push({});
                if (!a || !a.snapHc) {
                    return;
                }
                var has = false, any = false;
                (opt.series || []).forEach(function (sr) {
                    if ((sr[coll + 'Index'] || 0) === i && (sr.type === 'line' || sr.type === 'bar' || sr.type === 'scatter')) {
                        any = true;
                        has = has || sel[sr.name] !== false;
                    }
                });
                var key = coll + i;
                if (any && !has && !store[key]) {
                    store[key] = {label: a.axisLabel ? a.axisLabel.show : undefined, split: a.splitLine ? a.splitLine.show : undefined,
                        tick: a.axisTick ? a.axisTick.show : undefined};
                    out[i] = {axisLabel: {show: false}, splitLine: {show: false}, axisTick: {show: false}};
                    changed = true;
                } else if (has && store[key]) {
                    var o = store[key];
                    out[i] = {axisLabel: {show: o.label !== false}, splitLine: {show: !!o.split}, axisTick: {show: o.tick === undefined ? 'auto' : o.tick}};
                    delete store[key];
                    changed = true;
                }
            });
            patch[coll] = out;
        });
        if (changed) {
            chart.setOption(patch);
        }
    });
    // radar (RadarSeries): radar.snapHc = {axes: [{min, max, dataMin, dataMax}, ...]} = the Highcharts parallel
    // y axes; each axis gets the Highcharts scale for the current radius (ticks aligned across axes, like
    // Highcharts alignTicks); splitNumber = number of tick intervals.
    S.registerLayoutStep(function (chart) {
        var opt = chart.getOption(), radar = opt.radar && opt.radar[0];
        var meta = radar && radar.snapHc;
        if (!meta || !meta.axes || !meta.axes.length) {
            return;
        }
        var cs = chart.getModel().getComponent('radar', 0).coordinateSystem;
        var len = cs && cs.r;
        if (!(len > 0)) {
            return;
        }
        var ind = (radar.indicator || []).map(function (it, i) {
            var a = meta.axes[i] || {};
            var r = hcAxisScale({min: a.min, max: a.max, dataMin: a.dataMin, dataMax: a.dataMax, len: len,
                isRadial: true, alignToOthers: meta.axes.length > 1, softThreshold: false});
            var out = {};
            for (var k in it) {
                if (Object.prototype.hasOwnProperty.call(it, k)) {
                    out[k] = it[k];
                }
            }
            if (r) {
                out.min = r.min;
                out.max = r.max;
                out.__ticks = r.ticks.length;
            }
            return out;
        });
        var split = ind.length && ind[0].__ticks > 1 ? ind[0].__ticks - 1 : radar.splitNumber;
        var same = split === radar.splitNumber && ind.every(function (it, i) {
            return it.min === radar.indicator[i].min && it.max === radar.indicator[i].max;
        });
        ind.forEach(function (it) { delete it.__ticks; });
        if (!same) {
            chart.setOption({radar: {indicator: ind, splitNumber: split}});
        }
    });
    S.registerCreateHook(function (chart) {
        var again = function () {
            setTimeout(function () {
                if (!chart.isDisposed()) {
                    relayout(chart);
                }
            }, 0);
        };
        ['datazoom', 'legendselectchanged', 'legendselected', 'legendunselected'].forEach(function (ev) {
            chart.on(ev, again);
        });
    });
    // ---- slot F4 ----
    // F4: point markers and legend symbols like Highcharts. A widget marks its series with
    // snapHcMarker: {index: <Highcharts series index>, kind: 'line'|'area'|'column', enabled: true|false|undefined}.
    // Highcharts (Series.drawPoints): markers enabled when not set explicitly only if the closest distance between
    // two points is >= enabledThreshold (2) * radius (4) px; symbols cycle circle, diamond, square, triangle,
    // triangle-down by series index; legend: line series -> its marker (8 px), area/column -> a circle as big as
    // the legend font.
    var HC_SYMBOLS = [['circle', 0], ['diamond', 0], ['rect', 0], ['triangle', 0], ['triangle', 180]];
    // legend icon of a line series when the legend also has area/column series: ECharts has one icon size per
    // legend, so the 8 px marker symbol is drawn as a path centred in a box of the legend size (the two moveTo
    // points give the path its box)
    function hcLegendPath(sym, box) {
        var o = (box - 8) / 2, p = function (x, y) { return (o + x) + ',' + (o + y); };
        var shape = {
            'circle': 'M' + p(8, 4) + 'A4,4,0,1,1,' + p(0, 4) + 'A4,4,0,1,1,' + p(8, 4) + 'Z',
            'diamond': 'M' + p(4, 0) + 'L' + p(8, 4) + 'L' + p(4, 8) + 'L' + p(0, 4) + 'Z',
            'rect': 'M' + p(0, 0) + 'L' + p(8, 0) + 'L' + p(8, 8) + 'L' + p(0, 8) + 'Z',
            'triangle': sym[1] === 180 ? 'M' + p(0, 0) + 'L' + p(8, 0) + 'L' + p(4, 8) + 'Z' : 'M' + p(4, 0) + 'L' + p(8, 8) + 'L' + p(0, 8) + 'Z'
        }[sym[0]];
        return 'path://M0,0M' + box + ',' + box + shape;
    }
    function hcClosestPointPx(chart, seriesIndex) {
        var sm = chart.getModel().getSeriesByIndex(seriesIndex);
        var cs = sm && sm.coordinateSystem;
        if (!cs || cs.type !== 'cartesian2d') {
            return Infinity;
        }
        var xAxis = cs.getAxis('x').isHorizontal() ? cs.getAxis('x') : cs.getAxis('y');
        var data = sm.getData(), dim = data.mapDimension(xAxis.dim), xs = [];
        for (var i = 0; i < data.count(); i++) {
            var v = data.get(dim, i);
            if (hcNum(v)) {
                xs.push(xAxis.dataToCoord(v));
            }
        }
        xs.sort(function (a, b) { return a - b; });
        var best = Infinity;
        for (var j = 1; j < xs.length; j++) {
            var d = xs[j] - xs[j - 1];
            if (d > 0 && d < best) {
                best = d;
            }
        }
        return best;
    }
    function hcFitMarkers(chart) {
        var opt = chart.getOption(), list = opt.series || [], patch = [], changed = false;
        var allArea = true, any = false, anyArea = false, symOf = {};
        for (var i = 0; i < list.length; i++) {
            var s = list[i], m = s && s.snapHcMarker;
            patch.push({});
            if (!m) {
                continue;
            }
            any = true;
            var sym = HC_SYMBOLS[(m.index || 0) % HC_SYMBOLS.length];
            var radius = hcPick(m.radius, 4);
            var show = m.enabled !== undefined ? !!m.enabled : hcClosestPointPx(chart, i) >= 2 * radius;
            var want = {showSymbol: show, symbol: sym[0], symbolRotate: sym[1], symbolSize: 2 * radius,
                legendIcon: (m.kind === 'area' || m.kind === 'column') ? 'circle' : sym[0]};
            if (m.kind !== 'area' && m.kind !== 'column') {
                allArea = false;
            } else {
                anyArea = true;
            }
            symOf[i] = sym;
            if (m.kind === 'column') {
                delete want.showSymbol;
                delete want.symbol;
                delete want.symbolRotate;
                delete want.symbolSize;
            }
            for (var k in want) {
                if (Object.prototype.hasOwnProperty.call(want, k) && s[k] !== want[k]) {
                    patch[i] = want;
                    changed = true;
                    break;
                }
            }
        }
        if (!any) {
            return;
        }
        var lg = opt.legend && opt.legend[0], lgPatch = null;
        if (lg) {
            var fs = parseFloat(lg.textStyle && lg.textStyle.fontSize) || 12;
            var mixed = anyArea && !allArea;  // Highcharts: area/column symbol = font size, line marker = 8 px
            var size = (allArea || mixed) ? fs : 8;
            if (lg.itemWidth !== size || lg.itemHeight !== size) {
                lgPatch = {itemWidth: size, itemHeight: size};
            }
            // per-item icon: for line series ECharts ignores series.legendIcon and draws line + symbol;
            // a legend.data item icon gives the symbol alone, like Highcharts
            var iconOf = {};
            for (var q = 0; q < list.length; q++) {
                var pi = patch[q] && patch[q].legendIcon ? patch[q].legendIcon : (list[q] && list[q].snapHcMarker && list[q].legendIcon);
                if (pi && list[q].name !== undefined) {
                    var kind = list[q].snapHcMarker && list[q].snapHcMarker.kind;
                    if (mixed && symOf[q] && kind !== 'area' && kind !== 'column') {
                        pi = hcLegendPath(symOf[q], size);  // line series in a mixed legend
                    }
                    iconOf[list[q].name] = pi;
                }
            }
            var names = (lg.data && lg.data.length) ? lg.data : list.map(function (x) { return x && x.name; });
            var dataChanged = false;
            var data = names.filter(function (x) { return x !== undefined && x !== null; }).map(function (it) {
                var name = (it && typeof it === 'object') ? it.name : it;
                var icon = iconOf[name];
                if (!icon) {
                    return it;
                }
                var cur = (it && typeof it === 'object') ? it.icon : undefined;
                if (cur !== icon) {
                    dataChanged = true;
                }
                var o2 = (it && typeof it === 'object') ? Object.assign({}, it) : {name: name};
                o2.icon = icon;
                return o2;
            });
            if (dataChanged) {
                lgPatch = lgPatch || {};
                lgPatch.data = data;
            }
        }
        if (changed || lgPatch) {
            var o = {series: patch};
            if (lgPatch) {
                o.legend = lgPatch;
            }
            chart.setOption(o);
            if (lgPatch) {
                fitLegend(chart);  // the legend items changed size: wrap again
            }
        }
    }
    S.registerLayoutStep(hcFitMarkers);
    S.registerCreateHook(function (chart) {
        chart.on('datazoom', function () {
            setTimeout(function () {
                if (!chart.isDisposed()) {
                    hcFitMarkers(chart);
                }
            }, 0);
        });
    });
    // ---- slot F5 ----
    // F5: one-series tooltip like Highcharts (tooltip.shared false): of the series under the axis pointer, only the
    // point nearest to the mouse, by x first then by y (Highcharts findNearestPointBy 'x' + distR). A widget opts in
    // with tooltip: {trigger: 'axis', snapHcNearest: true}; the widget's formatter receives that single point.
    function hcNearestParams(chart, params, mouse) {
        if (!mouse || !params || params.length < 2) {
            return params;
        }
        var best = null;
        params.forEach(function (p) {
            var v = Array.isArray(p.value) ? p.value : [p.axisValue, p.value];
            if (v[1] === null || v[1] === undefined || v[1] === '' || (typeof v[1] === 'number' && isNaN(v[1]))) {
                return;
            }
            var px = null;
            try {
                px = chart.convertToPixel({seriesIndex: p.seriesIndex}, v);
            } catch (e) {
                px = null;
            }
            if (!px) {
                return;
            }
            var dx = Math.abs(px[0] - mouse[0]), dy = Math.abs(px[1] - mouse[1]);
            if (!best || dx < best.dx - 0.5 || (Math.abs(dx - best.dx) <= 0.5 && dy < best.dy)) {
                best = {p: p, dx: dx, dy: dy};
            }
        });
        return best ? [best.p] : params;
    }
    S.registerCreateHook(function (chart) {
        chart.getZr().on('mousemove', function (e) {
            chart.__snapMouse = [e.offsetX, e.offsetY];
        });
    });
    S.registerLayoutStep(function (chart) {
        var opt = chart.getOption(), tt = opt.tooltip && opt.tooltip[0];
        if (!tt || !tt.snapHcNearest || typeof tt.formatter !== 'function' || tt.formatter.__snapNearest) {
            return;
        }
        var original = tt.formatter;
        var wrapped = function (params, ticket, cb) {
            var list = Array.isArray(params) ? params : [params];
            return original.call(this, hcNearestParams(chart, list, chart.__snapMouse), ticket, cb);
        };
        wrapped.__snapNearest = true;
        chart.setOption({tooltip: {formatter: wrapped}});
    });
    // ---- slot F6 ----
    // F6: data label outline like Highcharts (dataLabels.style.textOutline '1px contrast' -> a 2 px stroke in the
    // colour that contrasts with the text: white for dark text, black for light text, Highcharts getContrast()).
    // Applies to series labels and gauge details of every ECharts chart, unless the widget set its own border.
    function hcContrast(color) {
        var c = String(color || '#000000').trim(), rgb = null, m;
        if ((m = /^#([0-9a-f]{3})$/i.exec(c))) {
            rgb = m[1].split('').map(function (h) { return parseInt(h + h, 16); });
        } else if ((m = /^#([0-9a-f]{6})/i.exec(c))) {
            rgb = [parseInt(m[1].slice(0, 2), 16), parseInt(m[1].slice(2, 4), 16), parseInt(m[1].slice(4, 6), 16)];
        } else if ((m = /^rgba?\(([^)]+)\)/i.exec(c))) {
            rgb = m[1].split(',').slice(0, 3).map(function (x) { return parseFloat(x); });
        }
        if (!rgb || rgb.some(function (x) { return isNaN(x); })) {
            return '#FFFFFF';
        }
        return rgb[0] + rgb[1] + rgb[2] > 1.8 * 255 ? '#000000' : '#FFFFFF';
    }
    S.registerLayoutStep(function (chart) {
        var list = chart.getOption().series || [], patch = [], changed = false;
        list.forEach(function (s, i) {
            var p = {};
            ['label', 'detail'].forEach(function (key) {
                var l = s && s[key];
                if (!l || l.show === false || s.snapHcNoOutline || l.textBorderWidth !== undefined && l.__snapOutline === undefined) {
                    return;
                }
                var col = typeof l.color === 'string' ? l.color : '#000000';
                var want = hcContrast(col);
                if (l.textBorderColor !== want || l.textBorderWidth !== 2) {
                    p[key] = {textBorderColor: want, textBorderWidth: 2, __snapOutline: true};
                    changed = true;
                }
            });
            patch.push(p);
        });
        if (changed) {
            chart.setOption({series: patch});
        }
    });
    S.hcContrast = hcContrast;
    // ---- slot F7 ----
    // F7: time x axis ticks like Highcharts (DateTimeAxis): interval = range * 100 px / axis length, never below the
    // closest distance between two points (minTickInterval = closestPointRange), rounded to a time unit and one of
    // its multiples (normalizeTimeTickInterval), ticks aligned on that unit like Time.getTimeTicks (in the time zone
    // of the ECharts labels: option useUTC); one point only -> one label at that point. A widget opts in with
    // xAxis: {type: 'time', snapHc: {units: <Highcharts xAxis.units or none>}}.
    var HC_TIME_UNITS = [['millisecond', 1, [1, 2, 5, 10, 20, 25, 50, 100, 200, 500]], ['second', 1000, [1, 2, 5, 10, 15, 30]],
        ['minute', 60000, [1, 2, 5, 10, 15, 30]], ['hour', 3600000, [1, 2, 3, 4, 6, 8, 12]], ['day', 86400000, [1, 2]],
        ['week', 604800000, [1, 2]], ['month', 2419200000, [1, 2, 3, 4, 6]], ['year', 31449600000, null]];
    function hcNormalizeWithMultiples(interval, multiples, magnitude) {
        var normalized = interval / magnitude, ret = interval;
        for (var i = 0; i < multiples.length; i++) {
            ret = multiples[i];
            if (normalized <= (multiples[i] + (multiples[i + 1] || multiples[i])) / 2) {
                break;
            }
        }
        return hcCF(ret * magnitude, -Math.round(Math.log(0.001) / Math.LN10));
    }
    var HC_UNIT_MS = {millisecond: 1, second: 1000, minute: 60000, hour: 3600000, day: 86400000, week: 604800000,
        month: 2419200000, year: 31449600000};
    // units: optional Highcharts xAxis.units ([[name, multiples], ...]) set by the widget
    function hcTimeTickInterval(range, len, closest, tpi, units) {
        var list = HC_TIME_UNITS;
        if (Array.isArray(units) && units.length) {
            list = units.map(function (u) { return [u[0], HC_UNIT_MS[u[0]], u[1]]; }).filter(function (u) { return u[1]; });
        }
        var ti = range * (tpi || 100) / Math.max(len, tpi || 100);
        if (closest > 0 && ti < closest) {
            ti = closest;
        }
        var u = list[list.length - 1];
        for (var i = 0; i < list.length; i++) {
            u = list[i];
            var next = list[i + 1];
            if (next && u[2] && ti <= (u[1] * u[2][u[2].length - 1] + next[1]) / 2) {
                break;
            }
        }
        var multiples = u[2];
        if (u[0] === 'year' && ti < 5 * u[1]) {
            multiples = [1, 2, 5];
        } else if (!multiples) {
            multiples = [1, 2, 2.5, 5, 10];
        }
        var count = hcNormalizeWithMultiples(ti / u[1], multiples, u[0] === 'year' ? Math.max(hcMagnitude(ti / u[1]), 1) : 1);
        return u[1] * count;
    }
    S.hcTimeTickInterval = hcTimeTickInterval;
    // the same as hcTimeTickInterval but returns {unitRange, count} (Highcharts normalizeTimeTickInterval)
    function hcTimeTickInfo(range, len, closest, tpi, units) {
        var ms = hcTimeTickInterval(range, len, closest, tpi, units);
        var list = Array.isArray(units) && units.length ? units.map(function (u) { return HC_UNIT_MS[u[0]]; }) :
            HC_TIME_UNITS.map(function (u) { return u[1]; });
        var unit = list[0];
        for (var i = 0; i < list.length; i++) {
            if (list[i] && ms >= list[i] && ms % list[i] === 0) {
                unit = list[i];
            }
        }
        return {unitRange: unit, count: Math.round(ms / unit)};
    }
    // port of Highcharts Time.getTimeTicks: ticks aligned on the unit (and its multiples), in UTC or local time
    function hcTimeTicks(min, max, info, utc, startOfWeek) {
        var U = HC_UNIT_MS, interval = info.unitRange, count = info.count || 1, sow = hcPick(startOfWeek, 1);
        var d = new Date(min);
        var get = function (k) { return d[(utc ? 'getUTC' : 'get') + k](); };
        var set = function (k, v) { d[(utc ? 'setUTC' : 'set') + k](v); };
        var make = function (y, mo, da, h) {
            return utc ? Date.UTC(y, mo, da || 1, h || 0) : new Date(y, mo, da || 1, h || 0).getTime();
        };
        set('Milliseconds', interval >= U.second ? 0 : count * Math.floor(get('Milliseconds') / count));
        if (interval >= U.second) {
            set('Seconds', interval >= U.minute ? 0 : count * Math.floor(get('Seconds') / count));
        }
        if (interval >= U.minute) {
            set('Minutes', interval >= U.hour ? 0 : count * Math.floor(get('Minutes') / count));
        }
        if (interval >= U.hour) {
            set('Hours', interval >= U.day ? 0 : count * Math.floor(get('Hours') / count));
        }
        if (interval >= U.day) {
            set('Date', interval >= U.month ? 1 : Math.max(1, count * Math.floor(get('Date') / count)));
        }
        var minYear;
        if (interval >= U.month) {
            set('Month', interval >= U.year ? 0 : count * Math.floor(get('Month') / count));
            minYear = get('FullYear');
        }
        if (interval >= U.year) {
            minYear -= minYear % count;
            set('FullYear', minYear);
        }
        if (interval === U.week) {
            var day = get('Day');
            set('Date', get('Date') - day + sow + (day < sow ? -7 : 0));
        }
        minYear = get('FullYear');
        var minMonth = get('Month'), minDate = get('Date'), minHours = get('Hours');
        var start = d.getTime();
        var variableDay = !utc && (max - start > 4 * U.month || new Date(start).getTimezoneOffset() !== new Date(max).getTimezoneOffset());
        var out = [], t = start, i = 1;
        while (t < max && out.length < 10000) {
            out.push(t);
            if (interval === U.year) {
                t = make(minYear + i * count, 0);
            } else if (interval === U.month) {
                t = make(minYear, minMonth + i * count);
            } else if (variableDay && (interval === U.day || interval === U.week)) {
                t = make(minYear, minMonth, minDate + i * count * (interval === U.day ? 1 : 7));
            } else if (variableDay && interval === U.hour && count > 1) {
                t = make(minYear, minMonth, minDate, minHours + i * count);
            } else {
                t += interval * count;
            }
            i++;
        }
        out.push(t);
        return out.filter(function (x) { return x >= min && x <= max; });
    }
    S.hcTimeTicks = hcTimeTicks;
    S.hcTimeTickInfo = hcTimeTickInfo;
    // true when a dataZoom (inside, slider or the toolbox zoom) shows only a part of x axis i
    function hcXZoomed(opt, i) {
        return (opt.dataZoom || []).some(function (dz) {
            var idx = dz.xAxisIndex;
            var mine = idx === undefined ? (dz.yAxisIndex === undefined || dz.yAxisIndex === 'none') : [].concat(idx).indexOf(i) >= 0;
            return mine && ((dz.start !== undefined && dz.start > 0) || (dz.end !== undefined && dz.end < 100));
        });
    }
    function hcFitTimeAxes(chart) {
        var opt = chart.getOption(), list = opt.xAxis || [], patch = [], changed = false;
        for (var i = 0; i < list.length; i++) {
            patch.push({});
            var a = list[i];
            if (!a || a.type !== 'time' || !a.snapHc) {
                continue;
            }
            var axisModel = chart.getModel().getComponent('xAxis', i);
            var axis = axisModel && axisModel.axis;
            if (!axis || !axis.grid) {
                continue;
            }
            var xs = [];
            var closest = Infinity;
            chart.getModel().eachSeries(function (sm) {
                var cs = sm.coordinateSystem;
                if (!cs || cs.type !== 'cartesian2d' || cs.getAxis('x') !== axis) {
                    return;
                }
                var data = sm.getData(), dim = data.mapDimension('x'), own = [];
                for (var k = 0; k < data.count(); k++) {
                    var v = data.get(dim, k);
                    if (hcNum(v)) {
                        own.push(v);
                        xs.push(v);
                    }
                }
                own.sort(function (p, q) { return p - q; });
                for (var j = 1; j < own.length; j++) {
                    if (own[j] - own[j - 1] > 0 && own[j] - own[j - 1] < closest) {
                        closest = own[j] - own[j - 1];
                    }
                }
            });
            if (!xs.length) {
                continue;
            }
            var lo = Math.min.apply(null, xs), hi = Math.max.apply(null, xs);
            var single = chart.__snapTimeSingle || (chart.__snapTimeSingle = {});
            var want = null;
            if (lo === hi) {
                if (single[i] !== lo) {
                    want = {min: lo - 1, max: hi + 1, axisLabel: {customValues: [lo]}, axisTick: {customValues: [lo]}};
                    // Highcharts labels a one-point axis (range 2 ms) with the millisecond format
                    var fmt = a.axisLabel && a.axisLabel.formatter;
                    if (fmt && typeof fmt === 'object' && fmt.millisecond && !chart.__snapTimeFmt) {
                        chart.__snapTimeFmt = fmt;
                        want.axisLabel.formatter = fmt.millisecond;
                    }
                    single[i] = lo;
                }
            } else {
                var wasSingle = single[i] !== undefined;
                var ext = axis.scale.getExtent();
                // Highcharts xAxis minPadding/maxPadding 0.01: the extremes are the data extremes +- 1% of the range,
                // except after a zoom (setExtremes: the selected window, no padding)
                var zoomed = !wasSingle && (hcXZoomed(opt, i) ||
                    (hcNum(a.min) && hcNum(a.max) && (ext[0] > a.min + 1 || ext[1] < a.max - 1)));  // toolbox zoom
                var padLo = zoomed ? 0 : (hi - lo) * hcPick(a.snapHc.minPadding, 0.01);
                var padHi = zoomed ? 0 : (hi - lo) * hcPick(a.snapHc.maxPadding, 0.01);
                var range = zoomed ? (Math.max(ext[1] - ext[0], 0) || (hi - lo)) : hi - lo + padLo + padHi;
                // Highcharts computes the ticks with the provisional plot width (chart width - 2 x 10 px spacing - a side
                // legend, before the y-axis labels take their place) and redoes them only if the final width is more
                // than 10% smaller (Chart.render: redoHorizontal)
                var finalLen = axis.grid.getRect().width, prov = chart.getWidth() - 20;
                var lgModel = chart.getModel().getComponent('legend');
                if (lgModel && lgModel.get('show') !== false && lgModel.get('orient') === 'vertical') {
                    var lgView = chart.getViewOfComponentModel(lgModel);
                    var lgRect = lgView && lgView.group && lgView.group.getBoundingRect();
                    if (lgRect) {
                        // Highcharts: marginRight = legend width (its padding included, ~12 px more than the ECharts
                        // content box) + legend margin 12 px; plotLeft = spacingLeft 10 px
                        prov = chart.getWidth() - 10 - Math.max(10, lgRect.width + 24);
                    }
                }
                var len = (prov > 0 && prov / finalLen <= 1.1) ? prov : finalLen;
                var info = hcTimeTickInfo(range, len, isFinite(closest) ? closest : 0, a.snapHc.tickPixelInterval, a.snapHc.units);
                // ECharts 6 does not keep minInterval/maxInterval on time axes: give it the Highcharts tick positions
                var lo2 = zoomed ? ext[0] : lo - padLo, hi2 = zoomed ? ext[1] : hi + padHi;
                var ticks = hcTimeTicks(lo2, hi2, info, !!opt.useUTC);
                var cur = a.axisLabel && a.axisLabel.customValues;
                if (wasSingle || JSON.stringify(cur || null) !== JSON.stringify(ticks)) {
                    want = {axisLabel: {customValues: ticks}, axisTick: {customValues: ticks}};
                }
                if (!zoomed && (a.min !== lo2 || a.max !== hi2)) {
                    want = want || {};
                    want.min = lo2;
                    want.max = hi2;
                }
                if (wasSingle) {
                    delete single[i];
                    if (chart.__snapTimeFmt) {
                        want = want || {};
                        want.axisLabel = want.axisLabel || {};
                        want.axisLabel.formatter = chart.__snapTimeFmt;
                        delete chart.__snapTimeFmt;
                    }
                }
            }
            if (want) {
                patch[i] = want;
                changed = true;
            }
        }
        if (changed) {
            chart.setOption({xAxis: patch});
        }
    }
    S.registerLayoutStep(hcFitTimeAxes);
    S.registerCreateHook(function (chart) {
        chart.on('datazoom', function () {
            setTimeout(function () {
                if (!chart.isDisposed()) {
                    hcFitTimeAxes(chart);
                }
            }, 0);
        });
    });
    // ---- slot F8 ----
    // F8: radar size and position like Highcharts (polar pane size 85%, centred in the plot area). Highcharts plot area
    // = chart - spacing (10 top/left/right, 15 bottom) - legend at the bottom (rows x line height + 11, + 12 margin).
    // A widget opts in with radar: {snapHcPane: true}. Replaces the legend-fit move of the radar (fitRadar).
    S.registerLayoutStep(function (chart) {
        var opt = chart.getOption(), radar = opt.radar && opt.radar[0];
        if (!radar || !radar.snapHcPane) {
            return;
        }
        var W = chart.getWidth(), H = chart.getHeight(), legendBlock = 0;
        var lgModel = chart.getModel().getComponent('legend');
        if (lgModel && lgModel.get('show') !== false && (opt.legend[0].data || []).length !== 0) {
            var view = chart.getViewOfComponentModel(lgModel);
            var r = view && view.getContentGroup ? view.getContentGroup().getBoundingRect() : null;
            if (r && r.height > 0) {
                legendBlock = r.height + 11 + 12;  // Highcharts: rows x line + 11, legend margin 12
            }
        }
        var plotW = W - 20, plotH = H - 10 - 15 - legendBlock;
        if (!(plotW > 0) || !(plotH > 0)) {
            return;
        }
        var want = {center: [Math.round((10 + plotW / 2) * 100) / 100, Math.round((10 + plotH / 2) * 100) / 100], radius: Math.round(0.85 * Math.min(plotW, plotH) / 2 * 100) / 100};
        // the legend fit (fitRadar) must keep these values: make them its base
        chart.__snapLegendBase = {center: want.center.slice(), radius: want.radius};
        if (JSON.stringify([radar.center, radar.radius]) !== JSON.stringify([want.center, want.radius])) {
            chart.setOption({radar: want});
            setTimeout(function () {  // the axis scales (F3) depend on the radius
                if (!chart.isDisposed()) {
                    relayout(chart);
                }
            }, 0);
        }
    });
    // ---- slot F9 ----
    // F9: radar grid like Highcharts: rings width 1 (chart.parallelAxes.gridLineWidth overrides the widget's grid
    // width in Highcharts), spokes = the Highcharts axis lines (#ccd6eb, 2 px), scale labels #999999 (parallelAxes
    // labels colour overrides the widget's), and no rings while every series is hidden (Highcharts hides the empty
    // y axes' grid). A widget opts in with radar: {snapHcGrid: true}.
    S.registerLayoutStep(function (chart) {
        var opt = chart.getOption(), radar = opt.radar && opt.radar[0];
        if (!radar || !radar.snapHcGrid) {
            return;
        }
        var lg = opt.legend && opt.legend[0], sel = (lg && lg.selected) || {};
        var names = (lg && lg.data && lg.data.length) ? lg.data.map(function (d) { return d && typeof d === 'object' ? d.name : d; })
            : (opt.series || []).map(function (s) { return s.name; });
        var anyVisible = names.some(function (n) { return sel[n] !== false; });
        var sl = radar.splitLine || {}, al = radar.axisLine || {}, lab = radar.axisLabel || {};
        var want = {
            splitLine: {show: anyVisible, lineStyle: {width: 1}},
            axisLine: {lineStyle: {color: '#ccd6eb', width: 2}},
            axisLabel: {color: '#999999'}
        };
        if (sl.show !== want.splitLine.show || (sl.lineStyle || {}).width !== 1 || (al.lineStyle || {}).color !== '#ccd6eb' ||
            (al.lineStyle || {}).width !== 2 || lab.color !== '#999999') {
            chart.setOption({radar: want});
        }
    });
    S.registerCreateHook(function (chart) {
        ['legendselectchanged', 'legendselected', 'legendunselected'].forEach(function (ev) {
            chart.on(ev, function () {
                setTimeout(function () {
                    if (!chart.isDisposed()) {
                        relayout(chart);
                    }
                }, 0);
            });
        });
    });
    // ---- slot F10 ----
    // F10: gauge pane like Highcharts: pane radius = size x min(plot width, plot height) / 2, centre at (cx, cy) of
    // the plot area (chart - 10 px spacing top/sides, 15 px bottom). A series opts in with
    // snapHcPane: {cx: 0.5, cy: 0.5|0.85, size: 0.98|1, k: <its radius / pane radius> (number or [inner, outer])}.
    S.registerLayoutStep(function (chart) {
        var list = chart.getOption().series || [], W = chart.getWidth(), H = chart.getHeight(), patch = [], changed = false;
        var plotW = W - 20, plotH = H - 25;
        list.forEach(function (s) {
            var m = s && s.snapHcPane;
            if (!m || !(plotW > 0) || !(plotH > 0)) {
                patch.push({});
                return;
            }
            var R = hcPick(m.size, 1) * Math.min(plotW, plotH) / 2;
            var center = [Math.round((10 + hcPick(m.cx, 0.5) * plotW) * 10) / 10, Math.round((10 + hcPick(m.cy, 0.5) * plotH) * 10) / 10];
            var k = hcPick(m.k, 1);
            var radius = Array.isArray(k) ? k.map(function (x) { return Math.round(x * R * 10) / 10; }) : Math.round(k * R * 10) / 10;
            if (JSON.stringify([s.center, s.radius]) !== JSON.stringify([center, radius])) {
                patch.push({center: center, radius: radius});
                changed = true;
            } else {
                patch.push({});
            }
        });
        if (changed) {
            chart.setOption({series: patch});
        }
    });
    // ---- slot F11 ----
    // ---- slot F12 ----
    // F12: y-axis title placed like Highcharts: just left of the axis labels (title margin), never cut by the chart
    // edge. A widget opts in with yAxis: {nameLocation: 'middle', snapHcTitle: true}; the grid keeps containLabel.
    S.registerLayoutStep(function (chart) {
        var opt = chart.getOption(), list = opt.yAxis || [], patch = [], changed = false;
        list.forEach(function (a, i) {
            patch.push({});
            if (!a || !a.snapHcTitle || !a.name) {
                return;
            }
            var axis = chart.getModel().getComponent('yAxis', i).axis;
            var rect = axis && axis.grid && axis.grid.getRect();
            if (!rect) {
                return;
            }
            var fs = parseFloat(a.nameTextStyle && a.nameTextStyle.fontSize) || 12;
            var right = axis.position === 'right';
            var labelsW = right ? (chart.getWidth() - (rect.x + rect.width)) : rect.x;  // space taken by the labels
            var want = Math.max(fs, Math.round(labelsW - fs / 2 - 4));                   // title centre fs/2 + 4 px from the edge
            if (a.nameGap !== want) {
                patch[i] = {nameGap: want};
                changed = true;
            }
        });
        if (changed) {
            chart.setOption({yAxis: patch});
        }
    });
    // ---- slot F13 ----
    // F13: plot area height like Highcharts (cartesian charts with the legend at the bottom). Highcharts: plot top =
    // spacingTop 10 px; plot bottom = chart height - spacingBottom 15 - legend (rows x line height + 11 px, margin
    // 12 px) - x axis (label line height + 8 px, + title line height). The y-axis ticks depend on this height (F3).
    // A widget opts in with grid: {snapHcPlot: true} (grid with containLabel, no chart title); the legend fit
    // (fitLegend) keeps the margin set here.
    var hcLineHeight = function (fs) { return fs < 24 ? fs + 3 : Math.round(fs * 1.2); };
    function hcLegendRows(chart) {
        var lgModel = chart.getModel().getComponent('legend');
        var view = lgModel && chart.getViewOfComponentModel(lgModel);
        var items = view && view.getContentGroup ? view.getContentGroup().children() : [];
        var ys = {};
        for (var i = 0; i < items.length; i++) {
            ys[Math.round(items[i].y)] = true;
        }
        return Object.keys(ys).length;
    }
    S.registerLayoutStep(function (chart) {
        if (chart.__snapF13) {
            return;  // our own second pass
        }
        var opt = chart.getOption(), g = opt.grid && opt.grid[0];
        if (!g || !g.snapHcPlot || typeof g.top !== 'number' || typeof g.bottom !== 'number') {
            return;
        }
        var cs = chart.getModel().getComponent('grid', 0).coordinateSystem;
        var rect = cs && cs.getRect();
        if (!rect) {
            return;
        }
        var H = chart.getHeight(), lg = opt.legend && opt.legend[0], legendBlock = 0;
        if (lg && lg.show !== false && lg.orient !== 'vertical') {
            var rows = hcLegendRows(chart);
            if (rows) {
                legendBlock = rows * hcLineHeight(parseFloat(lg.textStyle && lg.textStyle.fontSize) || 12) + 11 + 12;
            }
        }
        var xa = opt.xAxis && opt.xAxis[0], xOff = 0;
        if (xa && xa.show !== false) {
            if (!xa.axisLabel || xa.axisLabel.show !== false) {
                var xl = xa.axisLabel || {}, lh = hcLineHeight(parseFloat(xl.fontSize) || 11), xoff = lh;
                if (xl.rotate && xa.type === 'category' && global.echarts && global.echarts.format) {
                    // F48: rotated names take length x sin + line x cos (Highcharts Axis.renderUnsquish / labelOffset)
                    var xf = (xl.fontWeight || 'normal') + ' ' + (xl.fontSize || 11) + 'px ' + (xl.fontFamily || 'sans-serif'), xw = 0;
                    (xa.data || []).forEach(function (d) {
                        var n = d && d.value !== undefined ? d.value : d;
                        if (typeof xl.formatter === 'function') { n = xl.formatter(n, 0); }
                        xw = Math.max(xw, global.echarts.format.getTextRect(String(n), xf).width);
                    });
                    var xr = Math.abs(xl.rotate) * Math.PI / 180;
                    xoff = Math.round(xw * Math.sin(xr) + lh * Math.cos(xr));
                }
                xOff += xoff + 8;
            }
            if (xa.name) {
                // Highcharts x-axis title: its line; a widget whose bottom axis is a Highcharts y axis (inverted bar
                // chart) passes snapHcPlot.xTitleGap (title + its 5 px margin)
                xOff += (g.snapHcPlot && typeof g.snapHcPlot.xTitleGap === 'number') ? g.snapHcPlot.xTitleGap :
                    (parseFloat(xa.nameTextStyle && xa.nameTextStyle.fontSize) || 11) + 2;
            }
        }
        var dTop = (g.snapHcPlot.top || 10) - rect.y;  // F48: top = below a subtitle
        var dBottom = (rect.y + rect.height) - (H - 15 - legendBlock - xOff);
        if (Math.abs(dTop) < 1 && Math.abs(dBottom) < 1) {
            return;
        }
        var top = Math.round(g.top + dTop), bottom = Math.max(0, Math.round(g.bottom + dBottom));
        if (typeof chart.__snapLegendBase === 'number') {
            chart.__snapLegendBase += bottom - g.bottom;  // fitLegend: base + legend rows = this margin
        }
        chart.setOption({grid: {top: top, bottom: bottom}});
        chart.__snapF13 = true;
        try {
            relayout(chart);  // axis ticks (F3, F7) for the new plot height
        } finally {
            chart.__snapF13 = false;
        }
    });
    // ---- slot F14 ----
    // ---- slot F15 ----
    // ---- slot F16 ----
    // ---- slot F17 ----
    // ---- slot F18 ----
    // (slots F25-F30 added 23 Nov 2026 here, before F19, so that no fix block touches them)
    // ---- slot F25 ----
    // ---- slot F26 ----
    // F26: overlapping data labels hidden like Highcharts (Chart.hideOverlappingLabels): labels in series order, then
    // point order; of two overlapping labels (touching counts) the one met later is hidden, a hidden label hides no
    // other. ECharts' hideOverlap keeps the label of the bigger element, so other labels stayed visible (dashboard 77
    // L01: the 3rd series kept all its labels, Highcharts none). A series opts in with snapHcLabelOverlap: true (no
    // labelLayout.hideOverlap): its labelLayout records each label's own rectangle and moves the hidden ones away.
    S.registerLayoutStep(function (chart) {
        var list = chart.getOption().series || [], idx = [], install = [], need = false;
        var st = chart.__snapF26 = chart.__snapF26 || {rects: {}, hidden: {}, sig: null};
        list.forEach(function (s, i) {
            install.push({});
            if (!s || !s.snapHcLabelOverlap || !s.label || !s.label.show) {
                return;
            }
            idx.push(i);
            if (!(typeof s.labelLayout === 'function' && s.labelLayout.__snapF26)) {
                var fn = function (p) {
                    var key = p.seriesIndex + '_' + p.dataIndex, r = p.labelRect;
                    st.rects[key] = r ? {x: r.x, y: r.y, width: r.width, height: r.height} : null;
                    return st.hidden[key] ? {x: -10000, y: -10000} : {};
                };
                fn.__snapF26 = true;
                install[i] = {labelLayout: fn};
                need = true;
            }
        });
        if (!idx.length) {
            return;
        }
        if (need) {
            st.rects = {};
            chart.setOption({series: install});  // renders: the labelLayout above records the rectangles
        }
        var model = chart.getModel(), labels = [], hidden = {};
        idx.forEach(function (i) {
            var sm = model.getSeriesByIndex(i), n = sm ? sm.getData().count() : 0;
            for (var k = 0; k < n; k++) {
                var r = st.rects[i + '_' + k];
                if (r && r.width > 0) {
                    labels.push({key: i + '_' + k, r: r});
                }
            }
        });
        var hit = function (a, b) {
            return !(b.x > a.x + a.width || b.x + b.width < a.x || b.y > a.y + a.height || b.y + b.height < a.y);
        };
        for (var a = 0; a < labels.length; a++) {
            for (var b = a + 1; b < labels.length; b++) {
                if (!hidden[labels[a].key] && !hidden[labels[b].key] && hit(labels[a].r, labels[b].r)) {
                    hidden[labels[b].key] = true;
                }
            }
        }
        var sig = JSON.stringify(hidden);
        if (sig !== st.sig) {
            st.sig = sig;
            st.hidden = hidden;
            chart.setOption({series: list.map(function () { return {}; })});  // labels laid out again with the new set
        }
    });
    // ---- slot F27 ----
    // F27: overlapping radar data labels hidden like Highcharts (Chart.hideOverlappingLabels, as F26 for lines):
    // labels in series order, then vertex order; of two overlapping labels the later one is hidden, a hidden label
    // hides no other. ECharts' hideOverlap kept the label of the bigger element. A radar series has one data item
    // whose vertices all share dataIndex 0, so each label is keyed by its vertex position (labelLayout params.rect).
    // A radar series opts in with snapHcRadarLabelOverlap: true (no labelLayout.hideOverlap).
    S.registerLayoutStep(function (chart) {
        var list = chart.getOption().series || [], install = [], any = false;
        var st = chart.__snapF27 = chart.__snapF27 || {rects: {}, order: [], hidden: {}, sig: null};
        list.forEach(function (s, i) {
            install.push({});
            if (!s || s.type !== 'radar' || !s.snapHcRadarLabelOverlap || !s.label || !s.label.show) {
                return;
            }
            any = true;
            if (!(typeof s.labelLayout === 'function' && s.labelLayout.__snapF27)) {
                var fn = function (p) {
                    var h = p.rect, r = p.labelRect;
                    var key = p.seriesIndex + '_' + p.dataIndex + '_' + (h ? Math.round(h.x) + '_' + Math.round(h.y) : '');
                    if (!(key in st.rects)) {
                        st.order.push({key: key, s: p.seriesIndex, d: p.dataIndex, n: st.order.length});
                    }
                    st.rects[key] = r ? {x: r.x, y: r.y, width: r.width, height: r.height} : null;
                    return st.hidden[key] ? {x: -10000, y: -10000} : {};
                };
                fn.__snapF27 = true;
                install[i] = {labelLayout: fn};
            }
        });
        if (!any) {
            return;
        }
        st.rects = {};
        st.order = [];
        chart.setOption({series: install});  // renders: the labelLayout records each label at the current layout
        var labels = st.order.filter(function (o) {
            var r = st.rects[o.key];
            return r && r.width > 0;
        }).sort(function (a, b) {
            return (a.s - b.s) || (a.d - b.d) || (a.n - b.n);
        });
        var hit = function (a, b) {
            return !(b.x > a.x + a.width || b.x + b.width < a.x || b.y > a.y + a.height || b.y + b.height < a.y);
        };
        var hidden = {};
        for (var a = 0; a < labels.length; a++) {
            for (var b = a + 1; b < labels.length; b++) {
                if (!hidden[labels[a].key] && !hidden[labels[b].key] && hit(st.rects[labels[a].key], st.rects[labels[b].key])) {
                    hidden[labels[b].key] = true;
                }
            }
        }
        var sig = JSON.stringify(hidden);
        if (sig !== st.sig) {
            st.sig = sig;
            st.hidden = hidden;
            chart.setOption({series: list.map(function () { return {}; })});  // labels laid out again with the new set
        }
    });
    // ---- slot F28 ----
    // ---- slot F29 ----
    // ---- slot F30 ----
    // F30: TimeTrend points added later (live data, CSBL "showTimeTrendFromExternalContent") widen the time axis like
    // Highcharts. The layout steps (F7) fix the x axis min/max from the data; appendPoint only replaced the series
    // data, so the axis kept the old extent and the new points were drawn outside the plot. The layout is now run
    // again after each appended point (ECharts charts only). While the user is zoomed in, Highcharts keeps the zoom
    // window (userMin/userMax) and only the full extent grows: ECharts' zoom window is a percentage of the axis, so a
    // new extent would move it; the layout then waits for the reset zoom ('restore'), which also keeps the added points.
    (function () {
        var plainAppend = S.appendPoint;
        var zoomed = function (chart) {
            return chart.getModel().findComponents({mainType: 'dataZoom'}).some(function (m) {
                var p = m.getPercentRange();
                return p[0] > 0.001 || p[1] < 99.999;
            });
        };
        S.appendPoint = function (target) {
            plainAppend.apply(this, arguments);
            var handle = getHandle(target), chart = handle && handle.lib === 'echarts' ? handle.chart : null;
            if (!chart || (chart.isDisposed && chart.isDisposed())) {
                return;
            }
            if (!chart.__snapF30) {
                // ECharts' restore goes back to the first options, without the points added since; Highcharts' Reset
                // zoom keeps them: the handle's data (kept by appendPoint) is set again, then the layout
                chart.__snapF30 = true;
                chart.on('restore', function () {
                    setTimeout(function () {
                        if (chart.isDisposed()) {
                            return;
                        }
                        var patch = (handle.data || []).map(function (d) { return d ? {data: d} : {}; });
                        if (patch.length) {
                            chart.setOption({series: patch});
                        }
                        relayout(chart);
                    }, 0);
                });
            }
            if (!zoomed(chart)) {
                relayout(chart);
            }
        };
    })();
    // ---- slot F19 ----
    // F19: pie centre and data labels like Highcharts 9.1.2.
    // Centre (PieSeries.getCenter): x/y % of the plot area less 2 x slicingRoom (2 x slicedOffset 10) on each side,
    // + slicingRoom; ECharts used % of the whole chart (2.5 px lower at 50%, 13 px at 25%).
    // Labels (PieSeries.translate labelPosition, drawDataLabels + H.distribute, getX, fixedOffset connector): angles
    // counted from Highcharts' start angle; outside labels (distance > 0) left/right of the connector end
    // (connectorPadding 5) in a box with padding 5 whose top is 10 px above the end point, each half spread by
    // H.distribute; inside labels (distance < 0) centred at radius + distance, box top 10 px above; lines fs + 3 px
    // apart. ECharts centred the label on its line end / in the middle of the ring. A pie series opts in with
    // snapHcPie: {distance: <dataLabels.distance>, center: [x, y], startAngle, endAngle (Highcharts degrees)}.
    var hcDistribute = function (boxes, len, maxDistance) {  // port of H.distribute (Core/Series/DataLabels.js)
        var i, overlapping = true, origBoxes = boxes, restBoxes = [], box, target, total = 0, reducedLen = origBoxes.reducedLen || len;
        var stable = function (arr, fn) {
            arr.forEach(function (b, k) { b.__ss = k; });
            arr.sort(function (a, b) { return fn(a, b) || a.__ss - b.__ss; });
        };
        var byTarget = function (a, b) { return a.target - b.target; };
        i = boxes.length;
        while (i--) {
            total += boxes[i].size;
        }
        if (total > reducedLen) {
            stable(boxes, function (a, b) { return (b.rank || 0) - (a.rank || 0); });
            i = 0;
            total = 0;
            while (total <= reducedLen) {
                total += boxes[i].size;
                i++;
            }
            restBoxes = boxes.splice(i - 1, boxes.length);
        }
        stable(boxes, byTarget);
        boxes = boxes.map(function (b) { return {size: b.size, targets: [b.target], align: b.align === undefined ? 0.5 : b.align}; });
        while (overlapping) {
            i = boxes.length;
            while (i--) {
                box = boxes[i];
                target = (Math.min.apply(0, box.targets) + Math.max.apply(0, box.targets)) / 2;
                box.pos = Math.min(Math.max(target - box.size * box.align, 0), len - box.size);
            }
            i = boxes.length;
            overlapping = false;
            while (i--) {
                if (i > 0 && boxes[i - 1].pos + boxes[i - 1].size > boxes[i].pos) {
                    boxes[i - 1].size += boxes[i].size;
                    boxes[i - 1].targets = boxes[i - 1].targets.concat(boxes[i].targets);
                    boxes[i - 1].align = 0.5;
                    if (boxes[i - 1].pos + boxes[i - 1].size > len) {
                        boxes[i - 1].pos = len - boxes[i - 1].size;
                    }
                    boxes.splice(i, 1);
                    overlapping = true;
                }
            }
        }
        origBoxes.push.apply(origBoxes, restBoxes);
        i = 0;
        boxes.some(function (b) {
            var posInCompositeBox = 0;
            return b.targets.some(function () {
                origBoxes[i].pos = b.pos + posInCompositeBox;
                if (typeof maxDistance !== 'undefined' && Math.abs(origBoxes[i].pos - origBoxes[i].target) > maxDistance) {
                    origBoxes.slice(0, i + 1).forEach(function (ob) { delete ob.pos; });
                    origBoxes.reducedLen = (origBoxes.reducedLen || len) - (len * 0.1);
                    if (origBoxes.reducedLen > len * 0.1) {
                        hcDistribute(origBoxes, len, maxDistance);
                    }
                    return true;
                }
                posInCompositeBox += origBoxes[i].size;
                i++;
                return false;
            });
        });
        stable(origBoxes, byTarget);
    };
    // Highcharts label positions of one pie series, in chart pixels: {k: {x, y, align, line: [[x, y] x 3]} | null (hidden)}
    var hcPieLabels = function (chart, si) {
        var sm = chart.getModel().getSeriesByIndex(si), m = sm && sm.get('snapHcPie');
        if (!m || !isFinite(Number(m.distance)) || Number(m.distance) === 0) {
            return null;
        }
        var data = sm.getData(), d = Number(m.distance), pad = m.padding === undefined ? 5 : m.padding;
        var cp = m.connectorPadding === undefined ? 5 : m.connectorPadding, fs = parseFloat(sm.get(['label', 'fontSize'])) || 12;
        var lh = fs < 24 ? fs + 3 : Math.round(fs * 1.2), plotTop = 10, plotLeft = 10, plotHeight = chart.getHeight() - 25;
        var connectorOffset = 10 + (Number(sm.get(['itemStyle', 'borderWidth'])) || 0);
        var halves = [[], []], points = [], key = [], out0 = {}, vDim = data.mapDimension('value');
        // angles as Highcharts computes them (getStartAndEndRadians, cumulative percentages), not ECharts' own sums
        var a0 = Number(m.startAngle) || 0, a1 = Number(m.endAngle);
        a1 = (isFinite(a1) && m.endAngle !== null && a1 > a0 && a1 - a0 < 360) ? a1 : a0 + 360;
        var startRad = (a0 - 90) * Math.PI / 180, circ = (a1 - 90) * Math.PI / 180 - startRad, total = 0, cumulative = 0;
        for (var j = 0; j < data.count(); j++) {
            var vj = data.get(vDim, j);
            total += (typeof vj === 'number' && vj >= 0) ? vj : 0;
        }
        for (var k = 0; k < data.count(); k++) {
            var lay = data.getItemLayout(k), g = data.getItemGraphicEl(k), t = g && g.getTextContent && g.getTextContent();
            var v = data.get(vDim, k), valid = typeof v === 'number' && !isNaN(v) && v >= 0;
            var start = startRad + cumulative * circ;
            cumulative += valid && total ? v / total : 0;
            if (!lay || !t || !valid) {
                continue;
            }
            var lines = String(t.style && t.style.text != null ? t.style.text : '').split('\n').length;
            var w = t.getBoundingRect().width;
            var angle = (start + startRad + cumulative * circ) / 2;
            if (angle > 1.5 * Math.PI) {
                angle -= 2 * Math.PI;
            } else if (angle < -Math.PI / 2) {
                angle += 2 * Math.PI;
            }
            var r = lay.r, cx = lay.cx - plotLeft, cy = lay.cy - plotTop;
            var p = {k: k, angle: angle, r: r, cx: cx, cy: cy, half: (angle < -Math.PI / 2 || angle > Math.PI / 2) ? 1 : 0,
                h: lines * lh - 1 + 2 * pad, w: w + 2 * pad, y: v,
                natural: {x: cx + Math.cos(angle) * (r + d), y: cy + Math.sin(angle) * (r + d)},
                breakAt: {x: cx + Math.cos(angle) * (r + Math.min(connectorOffset, d / 5)), y: cy + Math.sin(angle) * (r + Math.min(connectorOffset, d / 5))},
                touch: {x: cx + Math.cos(angle) * r, y: cy + Math.sin(angle) * r}};
            if (d < 0) {  // inside: centred at radius + distance (getX of the natural y), box top 10 px above
                out0[k] = {x: plotLeft + p.natural.x, y: plotTop + p.natural.y - 10 + pad + 1, align: 'center'};
            } else {
                halves[p.half].push(p);
            }
            points.push(p);
            key.push([k, Math.round(angle * 1000), Math.round(r), Math.round(cx * 10), Math.round(cy * 10), lines, Math.round(w)].join(':'));
        }
        key = key.join('|') + '|' + plotHeight;
        chart.__snapF19 = chart.__snapF19 || {};
        if (chart.__snapF19[si] && chart.__snapF19[si].key === key) {
            return chart.__snapF19[si].out;
        }
        var out = out0;
        var getX = function (y, p) {
            var a = Math.asin(Math.min(Math.max((y - p.cy) / (p.r + d), -1), 1));
            return p.cx + (p.half ? -1 : 1) * (Math.cos(a) * (p.r + d)) + (d > 0 ? (p.half ? -1 : 1) * pad : 0);
        };
        halves.forEach(function (pts, i) {
            if (!pts.length) {
                return;
            }
            pts.sort(function (a, b) { return (b.angle - a.angle) * (i - 0.5); });
            var positions = [], size, top, bottom;
            if (d > 0) {
                var R = pts[0].r, cY = pts[0].cy;
                top = Math.max(0, cY - R - d);
                bottom = Math.min(cY + R + d, plotHeight);
                pts.forEach(function (p) {
                    p.top = Math.max(0, p.cy - p.r - d);
                    p.bottom = Math.min(p.cy + p.r + d, plotHeight);
                    size = p.h || 21;
                    p.box = {target: p.natural.y - p.top + size / 2, size: size, rank: p.y};
                    positions.push(p.box);
                });
                var distLen = bottom + size - top;
                hcDistribute(positions, distLen, distLen / 5);
            }
            pts.forEach(function (p) {
                var y = p.natural.y;
                if (p.box) {
                    if (typeof p.box.pos === 'undefined') {
                        out[p.k] = null;
                        return;
                    }
                    y = p.top + p.box.pos;
                }
                var x = getX(y < p.top + 2 || y > p.bottom - 2 ? p.natural.y : y, p);
                var right = p.half === 1;
                out[p.k] = {
                    x: plotLeft + x + (right ? -cp - pad : cp + pad), y: plotTop + y - 10 + pad + 1, align: right ? 'right' : 'left',
                    line: [[plotLeft + p.touch.x, plotTop + p.touch.y], [plotLeft + p.breakAt.x, plotTop + p.breakAt.y], [plotLeft + x, plotTop + y]]
                };
            });
        });
        chart.__snapF19[si] = {key: key, out: out};
        return out;
    };
    S.registerLayoutStep(function (chart) {
        var list = chart.getOption().series || [], patch = [], changed = false;
        var plotW = chart.getWidth() - 20, plotH = chart.getHeight() - 25;
        list.forEach(function (s) {
            var m = s && s.type === 'pie' && s.snapHcPie, one = {};
            if (!m) {
                patch.push(one);
                return;
            }
            var room = 2 * (m.slicedOffset === undefined ? 10 : Number(m.slicedOffset)), c = m.center || ['50%', '50%'];
            var rel = function (v, len) {
                return (typeof v === 'string' && /%$/.test(v)) ? parseFloat(v) / 100 * len : (parseFloat(v) || 0);
            };
            if (plotW > 0 && plotH > 0) {
                var center = [Math.round((10 + room + rel(c[0], plotW - 2 * room)) * 100) / 100, Math.round((10 + room + rel(c[1], plotH - 2 * room)) * 100) / 100];
                if (JSON.stringify(s.center) !== JSON.stringify(center)) {
                    one.center = center;
                    changed = true;
                }
            }
            var d = Number(m.distance);
            if (isFinite(d) && d !== 0 && !(s.labelLayout && s.labelLayout.__snapF19)) {
                var orig = s.labelLayout, fs = parseFloat(s.label && s.label.fontSize) || 12;
                var fn = function (p) {
                    var pos = (hcPieLabels(chart, p.seriesIndex) || {})[p.dataIndex];
                    if (pos === undefined) {
                        return typeof orig === 'function' ? orig(p) : {};
                    }
                    if (pos === null) {  // Highcharts hides the labels H.distribute cannot place
                        return {x: -10000, y: -10000, labelLinePoints: [[-10000, -10000], [-10000, -10000], [-10000, -10000]]};
                    }
                    var lr = p.labelRect, rect = lr;
                    if (lr) {
                        rect = {x: pos.align === 'right' ? pos.x - lr.width : pos.align === 'center' ? pos.x - lr.width / 2 : pos.x, y: pos.y, width: lr.width, height: lr.height};
                    }
                    var res = typeof orig === 'function' ? (orig(Object.assign({}, p, {labelRect: rect, align: pos.align})) || {}) : {};
                    var out = {x: pos.x, y: pos.y, align: pos.align, verticalAlign: 'top'};
                    if (pos.line) {
                        out.labelLinePoints = pos.line;
                    }
                    if (res.width !== undefined) {
                        out.width = res.width;
                    }
                    return out;
                };
                fn.__snapF19 = true;
                one.labelLayout = fn;
                one.label = {lineHeight: fs < 24 ? fs + 3 : Math.round(fs * 1.2)};
                one.labelLine = {smooth: false};
                changed = true;
            }
            patch.push(one);
        });
        if (changed) {
            chart.setOption({series: patch});
        }
    });
    // ---- slot F20 ----
    // ---- slot F21 ----
    // ---- slot F22 ----
    // ---- slot F23 ----
    // F23: radar grid drawn as many times as Highcharts draws it. Highcharts (parallel coordinates, polar) draws the
    // rings once per y axis (4 axes = 4 identical rings on top of each other, so they look darker than one ECharts
    // line) and each spoke twice: the x-axis grid line in the widget's grid colour and width, then the y-axis line
    // (#ccd6eb, 2 px, F9) over it. ECharts drew each line once. Here: hidden copies of the radar (same centre, radius,
    // splits; z 0, silent) draw the rings once per axis and the coloured spokes, the main radar (z 1) keeps its
    // #ccd6eb spokes and labels and no rings. A widget opts in with radar: {snapHcGrid: true, snapHcSpokes: {color, width}}.
    S.registerLayoutStep(function (chart) {
        var opt = chart.getOption(), radars = opt.radar || [], main = radars[0];
        if (!main || !main.snapHcGrid || !main.snapHcSpokes || !(main.indicator || []).length) {
            return;
        }
        var sl = main.splitLine || {}, ls = sl.lineStyle || {}, sp = main.snapHcSpokes;
        var ghost = function (extra) {
            var g = {snapHcGhost: true, silent: true, z: 0, center: main.center, radius: main.radius, startAngle: main.startAngle,
                shape: main.shape, splitNumber: main.splitNumber, triggerEvent: false,
                indicator: main.indicator.map(function (i) { return {name: '', min: i.min, max: i.max}; }),
                axisName: {show: false}, axisLabel: {show: false}, axisTick: {show: false}, splitArea: {show: false},
                axisLine: {show: false}, splitLine: {show: false}};
            for (var k in extra) {
                g[k] = extra[k];
            }
            return g;
        };
        var want = [{z: 1, splitLine: {lineStyle: {opacity: 0}}}];
        for (var i = 0; i < main.indicator.length; i++) {
            want.push(ghost({splitLine: {show: sl.show !== false, lineStyle: {color: ls.color, width: ls.width, type: ls.type || 'solid'}}}));
        }
        want.push(ghost({axisLine: {show: true, lineStyle: {color: sp.color, width: sp.width}}}));
        var sig = JSON.stringify(want) + radars.length;
        if (chart.__snapF23 !== sig || radars.length < want.length || radars[1].radius !== main.radius) {
            chart.__snapF23 = sig;
            chart.setOption({radar: want});
        }
    });
    // ---- slot F24 ----
    // F24: plot area left/right like Highcharts (Axis.getOffset, getTitlePosition), for grids with snapHcPlot (F13).
    // Highcharts: plot left = spacing 10 + for each axis on that side: label width + |labels.x| (15 in the widgets)
    // + if the axis has a title (rotated, middle): title margin 10 + title line height; plot right = spacing 10 + the
    // same for the opposite axes + a legend on the right (its width + legend.margin). The axis labels end |labels.x| px from the
    // axis line (ECharts: 8), the title baseline is axisTitleMargin px from it. ECharts used its own margins (plot
    // 7-12 px wider on the left, 10 px narrower on the right: zoom ranges and x ticks differed).
    // A y axis may pass snapHcLabelX (Highcharts labels.x, default 15). The grid keeps containLabel: only the
    // difference to the Highcharts edges is added to grid.left/right.
    var hcTextWidth = function (text, font) {
        var t = new global.echarts.graphic.Text({style: {text: String(text), font: font}});
        return t.getBoundingRect().width;
    };
    S.registerLayoutStep(function (chart) {
        if (chart.__snapF24) {
            return;  // our own second pass
        }
        var opt = chart.getOption(), g = opt.grid && opt.grid[0], model = chart.getModel();
        if (!g || !g.snapHcPlot || typeof g.left !== 'number' || typeof g.right !== 'number' || !global.echarts.graphic) {
            return;
        }
        var gm = model.getComponent('grid', 0), rect = gm && gm.coordinateSystem && gm.coordinateSystem.getRect();
        if (!rect) {
            return;
        }
        var sides = {left: 0, right: 0}, patch = [], changed = false;
        (opt.yAxis || []).forEach(function (a, i) {
            var p = {};
            patch.push(p);
            var am = model.getComponent('yAxis', i), axis = am && am.axis;
            if (!a || a.show === false || !axis) {
                return;
            }
            var side = axis.position === 'right' ? 'right' : 'left';
            var lx = Math.abs(typeof a.snapHcLabelX === 'number' ? a.snapHcLabelX : 15);
            var lm = am.getModel('axisLabel'), labelW = 0;
            if (lm.get('show') !== false) {
                var font = [lm.get('fontStyle') || 'normal', lm.get('fontWeight') || 'normal', (parseFloat(lm.get('fontSize')) || 12) + 'px',
                    lm.get('fontFamily') || 'sans-serif'].join(' ');
                // Highcharts caches text sizes by the text with its digits as 0: the first label of each pattern
                // gives the width of the others ("10" -> "20", "30"); SVG boxes ~0.04 x font size wider than canvas
                var fsL = parseFloat(lm.get('fontSize')) || 12, seen = {};
                axis.getViewLabels().forEach(function (l) {
                    var key = String(l.formattedLabel).replace(/[0-9]/g, '0');
                    if (!(key in seen)) {
                        seen[key] = hcTextWidth(l.formattedLabel, font) + 0.04 * fsL;
                    }
                    labelW = Math.max(labelW, seen[key]);
                });
            }
            var padded = labelW ? labelW + lx : 0, block = padded;
            if ((a.axisLabel || {}).margin !== lx) {
                p.axisLabel = {margin: lx};
                changed = true;
            }
            if (a.name && a.nameLocation === 'middle') {
                var fsT = parseFloat(am.getModel('nameTextStyle').get('fontSize')) || 12;
                var hT = fsT < 24 ? fsT + 3 : Math.round(fsT * 1.2), atm = padded + 10;
                block = atm + hT;
                // ECharts puts the near edge of the rotated name nameGap px from the axis; Highcharts its baseline at
                // axisTitleMargin, the box from baseline - 0.8 line to baseline + 0.2 line
                var gap = Math.round((atm + Math.round(hT * 0.8) - hT) * 10) / 10;
                if (a.nameGap !== gap || a.snapHcTitle || (a.nameTextStyle || {}).lineHeight !== hT) {
                    p.nameGap = gap;
                    p.snapHcTitle = false;  // F12 would place it from the ECharts label space
                    p.nameTextStyle = {lineHeight: hT};
                    changed = true;
                }
            }
            if (sides[side] && a.offset !== sides[side]) {  // second axis on the same side: outside the first one
                p.offset = sides[side];
                changed = true;
            }
            sides[side] += block;
        });
        var lg = opt.legend && opt.legend[0], legendRight = 0;
        if (lg && lg.show !== false && lg.orient === 'vertical' && lg.right !== undefined && lg.right !== null) {
            var lgModel = model.getComponent('legend'), view = lgModel && chart.getViewOfComponentModel(lgModel);
            var lr = view && view.getContentGroup ? view.getContentGroup().getBoundingRect() : null;
            if (lr && lr.width > 0) {
                // Highcharts legend box: content with its 16 px symbol (ECharts: itemWidth) + 2 x 8 padding, then
                // legend.margin (12, or the widget's snapHcMargin) to the plot
                legendRight = lr.width - (parseFloat(lgModel.get('itemWidth')) || 25) + 16 + 16 +
                    (typeof lg.snapHcMargin === 'number' ? lg.snapHcMargin : 12);
            }
        }
        if (changed) {
            chart.setOption({yAxis: patch});
            rect = gm.coordinateSystem.getRect();
        }
        var wantLeft = Math.round(10 + sides.left), wantRight = Math.round(chart.getWidth() - 10 - sides.right - legendRight);
        var dLeft = wantLeft - rect.x, dRight = (rect.x + rect.width) - wantRight;
        if (Math.abs(dLeft) < 0.5 && Math.abs(dRight) < 0.5 && !changed) {
            return;
        }
        if (Math.abs(dLeft) >= 0.5 || Math.abs(dRight) >= 0.5) {
            chart.setOption({grid: {left: Math.round((g.left + dLeft) * 10) / 10, right: Math.max(0, Math.round((g.right + dRight) * 10) / 10)}});
        }
        chart.__snapF24 = true;
        try {
            relayout(chart);  // x ticks (F7) and y ticks (F3) for the new plot width
        } finally {
            chart.__snapF24 = false;
        }
    });
    // ---------- end of fixes ----------
})(window);
