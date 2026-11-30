/*
 * Highcharts is disabled on this installation (highchartsEnabled = false): no Highcharts code is loaded.
 * This stand-in (patches-echarts) keeps pages and widgets that still call Highcharts working without errors:
 * every chart they try to create shows "Chart not available in this edition" in its container.
 * Migrated widgets are not affected: SnapChart.isHighchartsAvailable() is false (flag snapChartDisabled),
 * so they draw with ECharts.
 */
(function (global) {
    'use strict';
    var MESSAGE = 'Chart not available in this edition';
    var PALETTE = ['#7cb5ec', '#434348', '#90ed7d', '#f7a35c', '#8085e9', '#f15c80', '#e4d354', '#2b908f', '#f45b5b', '#91e8e1'];
    var DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

    function isObject(o) {
        return o !== null && typeof o === 'object' && !Array.isArray(o) && !(o.nodeType);
    }

    function merge() {
        var out = {};
        for (var i = 0; i < arguments.length; i++) {
            var src = arguments[i];
            if (!isObject(src)) {
                continue;
            }
            for (var k in src) {
                if (Object.prototype.hasOwnProperty.call(src, k)) {
                    out[k] = (isObject(src[k]) && isObject(out[k])) ? merge(out[k], src[k]) : (isObject(src[k]) ? merge(src[k]) : src[k]);
                }
            }
        }
        return out;
    }

    var defaultOptions = {colors: PALETTE.slice(), lang: {}, global: {}, time: {}, chart: {}, credits: {}, exporting: {}};

    function pad(n, len) {
        n = String(n);
        while (n.length < (len || 2)) {
            n = '0' + n;
        }
        return n;
    }

    /** Same output as Highcharts.dateFormat (UTC) for the usual format codes. */
    function dateFormat(format, timestamp, capitalize) {
        if (format === undefined || format === null) {
            format = '%Y-%m-%d %H:%M:%S';
        }
        var d = new Date(isNaN(timestamp) ? Date.now() : Number(timestamp));
        if (isNaN(d.getTime())) {
            return 'Invalid date';
        }
        var map = {
            a: DAYS[d.getUTCDay()].substr(0, 3), A: DAYS[d.getUTCDay()], d: pad(d.getUTCDate()), e: (d.getUTCDate() < 10 ? ' ' : '') + d.getUTCDate(),
            w: d.getUTCDay(), b: MONTHS[d.getUTCMonth()].substr(0, 3), B: MONTHS[d.getUTCMonth()], m: pad(d.getUTCMonth() + 1),
            o: d.getUTCMonth() + 1, y: String(d.getUTCFullYear()).substr(2), Y: d.getUTCFullYear(), H: pad(d.getUTCHours()),
            k: d.getUTCHours(), I: pad((d.getUTCHours() % 12) || 12), l: (d.getUTCHours() % 12) || 12, M: pad(d.getUTCMinutes()),
            p: d.getUTCHours() < 12 ? 'AM' : 'PM', P: d.getUTCHours() < 12 ? 'am' : 'pm', S: pad(d.getUTCSeconds()), L: pad(d.getUTCMilliseconds(), 3)
        };
        var s = String(format).replace(/%([a-zA-Z])/g, function (all, c) {
            return Object.prototype.hasOwnProperty.call(map, c) ? map[c] : all;
        });
        return capitalize ? s.charAt(0).toUpperCase() + s.substr(1) : s;
    }

    /** Same output as Highcharts.numberFormat with its default English separators. */
    function numberFormat(number, decimals, decimalPoint, thousandsSep) {
        number = +number || 0;
        decimals = +decimals;
        var lang = defaultOptions.lang || {};
        var origDec = (number.toString().split('.')[1] || '').split('e')[0].length;
        if (decimals === -1) {
            decimals = Math.min(origDec, 20);
        } else if (isNaN(decimals)) {
            decimals = 2;
        }
        var fixed = Math.abs(number).toFixed(decimals);
        var parts = fixed.split('.');
        var dp = decimalPoint !== undefined ? decimalPoint : (lang.decimalPoint !== undefined ? lang.decimalPoint : '.');
        var ts = thousandsSep !== undefined ? thousandsSep : (lang.thousandsSep !== undefined ? lang.thousandsSep : ' ');
        var intPart = parts[0].length > 3 ? parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ts) : parts[0];
        return (number < 0 ? '-' : '') + intPart + (parts[1] ? dp + parts[1] : '');
    }

    /** Minimal Highcharts.Color: parses hex / rgb(a), supports setOpacity, brighten and get. */
    function Color(input) {
        if (!(this instanceof Color)) {
            return new Color(input);
        }
        this.input = input;
        this.rgba = [0, 0, 0, 1];
        this.ok = false;
        var m, s = typeof input === 'string' ? input.trim() : '';
        if ((m = /^#([0-9a-f]{3})$/i.exec(s))) {
            this.rgba = [parseInt(m[1][0] + m[1][0], 16), parseInt(m[1][1] + m[1][1], 16), parseInt(m[1][2] + m[1][2], 16), 1];
            this.ok = true;
        } else if ((m = /^#([0-9a-f]{6})([0-9a-f]{2})?$/i.exec(s))) {
            this.rgba = [parseInt(m[1].substr(0, 2), 16), parseInt(m[1].substr(2, 2), 16), parseInt(m[1].substr(4, 2), 16), m[2] ? parseInt(m[2], 16) / 255 : 1];
            this.ok = true;
        } else if ((m = /^rgba?\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)\s*(?:,\s*([\d.]+)\s*)?\)$/i.exec(s))) {
            this.rgba = [+m[1], +m[2], +m[3], m[4] !== undefined ? +m[4] : 1];
            this.ok = true;
        }
    }
    Color.prototype.setOpacity = function (a) {
        this.rgba[3] = a;
        return this;
    };
    Color.prototype.brighten = function (alpha) {
        for (var i = 0; i < 3; i++) {
            this.rgba[i] = Math.max(0, Math.min(255, Math.round(this.rgba[i] + 255 * alpha)));
        }
        return this;
    };
    Color.prototype.get = function (format) {
        if (!this.ok) {
            return this.input;
        }
        var r = this.rgba;
        if (format === 'rgb' || (!format && r[3] === 1)) {
            return 'rgb(' + r[0] + ',' + r[1] + ',' + r[2] + ')';
        }
        if (format === 'a') {
            return r[3];
        }
        return 'rgba(' + r.join(',') + ')';
    };

    function toElement(container) {
        if (!container) {
            return null;
        }
        if (typeof container === 'string') {
            return global.document ? global.document.getElementById(container) : null;
        }
        if (container.jquery) {
            return container[0] || null;
        }
        return container.nodeType === 1 ? container : null;
    }

    function showMessage(el) {
        if (!el) {
            return;
        }
        if (global.SnapChart && typeof global.SnapChart.showNotAvailable === 'function') {
            global.SnapChart.showNotAvailable(el, MESSAGE);
            return;
        }
        var box = global.document.createElement('div');
        box.className = 'snapChartNotAvailable';
        box.style.cssText = 'display:flex;align-items:center;justify-content:center;height:100%;width:100%;' +
            'text-align:center;padding:8px;box-sizing:border-box;font-size:13px;color:#888888;';
        box.textContent = MESSAGE;
        el.innerHTML = '';
        el.appendChild(box);
    }

    function noop() {
        return undefined;
    }

    // Inert value: any property is inert again, calling it returns inert, it converts to '' / 0.
    // Lets code like chart.series[0].update({...}) or chart.renderer.text(...).add() run without errors.
    var inert = (function () {
        if (typeof Proxy !== 'function') {
            return {};
        }
        var target = function () {};
        var p = new Proxy(target, {
            get: function (t, key) {
                if (key === Symbol.toPrimitive) {
                    return function (hint) { return hint === 'number' ? 0 : ''; };
                }
                if (key === 'length') {
                    return 0;
                }
                if (key === 'then' || key === 'toJSON' || key === 'nodeType' || key === 'jquery') {
                    return undefined;
                }
                if (key === Symbol.iterator) {
                    return function () { return [][Symbol.iterator](); };
                }
                return p;
            },
            apply: function () { return p; },
            construct: function () { return p; }
        });
        return p;
    }());

    /** Inert chart object: the usual properties exist and every method does nothing. */
    function DisabledChart(container, options, callback) {
        if (isObject(container) && !container.nodeType && !container.jquery) {
            callback = options;
            options = container;
            container = options && options.chart ? options.chart.renderTo : null;
        }
        var el = toElement(container);
        this.renderTo = el;
        this.container = el;
        this.options = merge(defaultOptions, options || {});
        this.series = inert;
        this.xAxis = inert;
        this.yAxis = inert;
        this.axes = inert;
        this.points = inert;
        this.renderer = inert;
        this.legend = inert;
        this.tooltip = inert;
        this.pointer = inert;
        this.chartWidth = el ? el.clientWidth : 0;
        this.chartHeight = el ? el.clientHeight : 0;
        this.snapChartDisabled = true;
        showMessage(el);
        var self = this;
        if (typeof Proxy === 'function') {
            // unknown properties of the chart are inert too
            self = new Proxy(this, {
                get: function (t, key) {
                    return (key in t || typeof key === 'symbol') ? t[key] : inert;
                }
            });
        }
        if (el && global.jQuery) {
            global.jQuery(el).data('snapChartDisabledChart', self);
        }
        if (typeof callback === 'function') {
            try {
                callback.call(self, self);
            } catch (e) {
                // the callback expects a real chart; ignore
            }
        }
        return self;
    }
    ['addSeries', 'addAxis', 'addCredits', 'destroy', 'drillUp', 'exportChart', 'exportChartLocal', 'get', 'getCSV',
        'getChartHTML', 'getDataRows', 'getSVG', 'getSelectedPoints', 'getSelectedSeries', 'getTable', 'hideLoading',
        'print', 'redraw', 'reflow', 'setClassName', 'setSize', 'setSubtitle', 'setTitle', 'showLoading', 'showResetZoom',
        'update', 'zoomOut', 'viewData', 'downloadCSV', 'downloadXLS'].forEach(function (m) {
        DisabledChart.prototype[m] = noop;
    });

    function makeChart(a, b, c) {
        return new DisabledChart(a, b, c);
    }

    function wrap(obj, method, func) {
        var proceed = obj[method];
        obj[method] = function () {
            var args = Array.prototype.slice.call(arguments);
            return func.apply(this, [function () {
                return typeof proceed === 'function' ? proceed.apply(this, arguments) : undefined;
            }].concat(args));
        };
    }

    var H = {
        snapChartDisabled: true,
        version: 'disabled',
        product: 'Highcharts (disabled)',
        charts: [],
        chart: makeChart,
        stockChart: makeChart,
        mapChart: makeChart,
        ganttChart: makeChart,
        Chart: DisabledChart,
        StockChart: DisabledChart,
        Color: Color,
        color: Color,
        dateFormat: dateFormat,
        numberFormat: numberFormat,
        merge: merge,
        wrap: wrap,
        extend: function (a, b) {
            a = a || {};
            for (var k in b) {
                if (Object.prototype.hasOwnProperty.call(b, k)) {
                    a[k] = b[k];
                }
            }
            return a;
        },
        each: function (arr, fn, ctx) {
            Array.prototype.forEach.call(arr || [], fn, ctx);
        },
        pick: function () {
            for (var i = 0; i < arguments.length; i++) {
                if (arguments[i] !== undefined && arguments[i] !== null) {
                    return arguments[i];
                }
            }
        },
        getOptions: function () {
            return defaultOptions;
        },
        setOptions: function (options) {
            defaultOptions = merge(defaultOptions, options || {});
            return defaultOptions;
        },
        addEvent: noop,
        removeEvent: noop,
        fireEvent: noop,
        seriesTypes: {},
        Series: function () {},
        Point: function () {},
        Axis: function () {},
        Pointer: function () {},
        Tooltip: function () {},
        Legend: function () {},
        SVGRenderer: function () {},
        Renderer: function () {},
        time: {dateFormat: dateFormat},
        defaultOptions: defaultOptions
    };
    // Module stubs call nothing, but some code tests for these modules on the prototype
    H.Series.prototype = {};
    H.Point.prototype = {};
    H.Axis.prototype = {};

    global.Highcharts = H;

    // jQuery plugin $(el).highcharts(options) / $(el).highcharts() (getter: undefined, as for an element without chart)
    function installJQueryPlugin() {
        var $ = global.jQuery;
        if (!$ || !$.fn || $.fn.highcharts && $.fn.highcharts.snapChartDisabled) {
            return;
        }
        $.fn.highcharts = function () {
            var args = Array.prototype.slice.call(arguments);
            if (this[0] && args.length) {
                if (typeof args[0] === 'string') {
                    // $(el).highcharts('StockChart', options)
                    args.shift();
                }
                new DisabledChart(this[0], args[0], args[1]);
                return this;
            }
            // getter: the stand-in chart created on this element, else undefined (as Highcharts)
            return this[0] ? $(this[0]).data('snapChartDisabledChart') : undefined;
        };
        $.fn.highcharts.snapChartDisabled = true;
    }
    installJQueryPlugin();
    if (global.document && global.document.addEventListener) {
        global.document.addEventListener('DOMContentLoaded', installJQueryPlugin);
    }
}(typeof window !== 'undefined' ? window : this));
