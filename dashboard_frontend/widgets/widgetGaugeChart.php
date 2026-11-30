<?php
/* Dashboard Builder.
   Copyright (C) 2018 DISIT Lab https://www.disit.org - University of Florence

   This program is free software: you can redistribute it and/or modify
   it under the terms of the GNU Affero General Public License as
   published by the Free Software Foundation, either version 3 of the
   License, or (at your option) any later version.
   This program is distributed in the hope that it will be useful,
   but WITHOUT ANY WARRANTY; without even the implied warranty of
   MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
   GNU Affero General Public License for more details.
   You should have received a copy of the GNU Affero General Public License
   along with this program.  If not, see <http://www.gnu.org/licenses/>. */
   include('../config.php');
   header("Cache-Control: private, max-age=$cacheControlMaxAge");
?>

<script type="text/javascript">
    var colors = {
      GREEN: '#008800',
      ORANGE: '#FF9933',
      LOW_YELLOW: '#ffffcc',
      RED: '#FF0000'
    };

    $(document).ready(function <?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>(firstLoad, metricNameFromDriver, widgetTitleFromDriver, widgetHeaderColorFromDriver, widgetHeaderFontColorFromDriver, fromGisExternalContent, fromGisExternalContentServiceUri, fromGisExternalContentField, fromGisExternalContentRange, /*randomSingleGeoJsonIndex,*/ fromGisMarker, fromGisMapRef, fromGisFakeId)  
    {
        <?php
            $link = mysqli_connect($host, $username, $password);
            if (checkWidgetNameInDashboard($link, $_REQUEST['name_w'], $_REQUEST['id_dashboard']) === false) {
                eventLog("Returned the following ERROR in widgetGaugeChart.php for the widget ".escapeForHTML($_REQUEST['name_w'])." is not instantiated or allowed in this dashboard.");
                exit();
            }
        ?> 
                
        var hostFile = "<?= escapeForJS($_REQUEST['hostFile']) ?>";
        var widgetName = "<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>";
        var widgetHeight = "<?= escapeForJS($_REQUEST['size_rows']) ?>";
        var fontSize, fontColor, chartColor, timeToReload, showHeader, hasTimer, showTitle, widgetHeaderColor, widgetContentColor, widgetHeaderFontColor,
            styleParameters, metricType, metricData, pattern, udm, seriesObj, widgetParameters, minGauge, maxGauge, shownValue, plotBands,
            plotBandObj, paneObj, yObj, solidGaugeObj, chart, alarmSet, labelsObj, labelObj, sizeRows, sizeCols, hasNegativeValues, metricName, widgetTitle, countdownRef, appId, flowId, nrMetricType, idMetric,
            urlToCall, webSocket, openWs, manageIncomingWsMsg, sm_based, rowParameters, sm_field, originalMetricType, openWsConn, wsClosed, dataLabelsFontSize, dataLabelsFontColor, chartLabelsFontSize, chartLabelsFontColor, dateTime = null;
        var metricName = "<?= escapeForJS($_REQUEST['id_metric']) ?>";
        var elToEmpty = $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartContainer");
        var wsRetryActive, wsRetryTime = null;
        // --- patches-echarts (Phase 2): chart library. Widget choice = styleParameters.chartLibrary, else the platform default.
        var chartLibraryDefault = "<?= (isset($chartLibraryDefault) && $chartLibraryDefault === 'echarts') ? 'echarts' : 'highcharts' ?>";
        // --- end patches-echarts ---
        var pattern = /Percentuale\//;
        var thresholdObject = null;
        var embedWidget = <?= $_REQUEST['embedWidget']=='true'?'true':'false' ?>;
        var embedWidgetPolicy = '<?= escapeForJS($_REQUEST['embedWidgetPolicy']) ?>';	
        var headerHeight = 25;
        var needWebSocket = false;
        var scaleFactor = null;
        var udmFromUserOptions = null;
        var rowParametersUrl = null;
        var decPlaces = 1;

        console.log("Entrato in widgetGaugeChart --> " + widgetName);
        
        $(document).off('changeMetricFromButton_' + widgetName);
        $(document).on('changeMetricFromButton_' + widgetName, function(event) 
        {
            if((event.targetWidget === widgetName) && (event.newMetricName !== "noMetricChange"))
            {
                clearInterval(countdownRef); 
                $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_content").hide();
                <?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>(true, event.newMetricName, event.newTargetTitle, event.newHeaderAndBorderColor, event.newHeaderFontColor, false, null, null, /*null,*/ null, null, null);
            }
        });
        
        $(document).off('mouseOverLastDataFromExternalContentGis_' + widgetName);
        $(document).on('mouseOverLastDataFromExternalContentGis_' + widgetName, function(event) 
        {
            widgetOriginalBorderColor = $("#" + widgetName).css("border-color");
            $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_titleDiv").html(event.widgetTitle);
            $("#" + widgetName).css("border-color", event.color1);
            $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_header").css("background", event.color1);
            $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_header").css("background", "-webkit-linear-gradient(left, " + event.color1 + ", " + event.color2 + ")");
            $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_header").css("background", "-o-linear-gradient(left, " + event.color1 + ", " + event.color2 + ")");
            $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_header").css("background", "-moz-linear-gradient(left, " + event.color1 + ", " + event.color2 + ")");
            $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_header").css("background", "linear-gradient(to left, " + event.color1 + ", " + event.color2 + ")");
            $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_header").css("color", "black");
        });
        
        $(document).off('mouseOutLastDataFromExternalContentGis_' + widgetName);
        $(document).on('mouseOutLastDataFromExternalContentGis_' + widgetName, function(event) 
        {
            $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_titleDiv").html(widgetTitle);
            $("#" + widgetName).css("border-color", widgetOriginalBorderColor);
            $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_header").css("background", widgetHeaderColor);
            $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_header").css("color", widgetHeaderFontColor);
        });
        
        $(document).off('showLastDataFromExternalContentGis_' + widgetName);
        $(document).on('showLastDataFromExternalContentGis_' + widgetName, function(event) 
        {
            if(event.targetWidget === widgetName)
            {
                clearInterval(countdownRef); 
                $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_content").hide();
                <?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>(true, metricName, event.widgetTitle, event.color1, "black", true, event.serviceUri, event.field, null, /*event.randomSingleGeoJsonIndex,*/ event.marker, event.mapRef, event.fakeId);
            }
        });
        
        $(document).off('restoreOriginalLastDataFromExternalContentGis_' + widgetName);
        $(document).on('restoreOriginalLastDataFromExternalContentGis_' + widgetName, function(event) 
        {
            if(event.targetWidget === widgetName)
            {
                clearInterval(countdownRef); 
                $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_content").hide();
                <?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>(true, metricName, "<?= sanitizeTitle($_REQUEST['title_w']) ?>", "<?= escapeForJS($_REQUEST['frame_color_w']) ?>", "<?= escapeForJS($_REQUEST['headerFontColor']) ?>", false, /*null,*/ null, null, null);
            }
        });
		
	$(document).off('resizeHighchart_' + widgetName);
        $(document).on('resizeHighchart_' + widgetName, function(event) 
        {
            showHeader = event.showHeader;
            SnapChart.resize('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartContainer'); // patches-echarts: was .highcharts().reflow()
        });
        
        // --- patches-echarts (Phase 2): Highcharts or ECharts, chosen per widget ---
        function gaugeChartLibrary() {
            return SnapChart.resolveLibrary(styleParameters ? styleParameters.chartLibrary : null, chartLibraryDefault, true);
        }

        // Threshold plotBands -> ECharts axisLine colour stops (0..1). Later band wins, gaps transparent.
        function gaugeBandStops(min, max, bands) {
            var span = max - min;
            if (!(span > 0)) {
                return [[1, 'rgba(0,0,0,0)']];
            }
            var list = [], edges = [0, 1], i;
            for (i = 0; i < (bands || []).length; i++) {
                var b = bands[i];
                if (!b) {
                    continue;
                }
                var a = Math.max(0, Math.min(1, (parseFloat(b.from) - min) / span));
                var z = Math.max(0, Math.min(1, (parseFloat(b.to) - min) / span));
                if (isNaN(a) || isNaN(z) || z <= a) {
                    continue;
                }
                list.push({from: a, to: z, color: b.color});
                edges.push(a, z);
            }
            edges.sort(function (x, y) { return x - y; });
            var stops = [];
            for (i = 1; i < edges.length; i++) {
                if (edges[i] <= edges[i - 1]) {
                    continue;
                }
                var mid = (edges[i] + edges[i - 1]) / 2, color = 'rgba(0,0,0,0)';
                for (var j = 0; j < list.length; j++) {
                    if (list[j].from <= mid && mid <= list[j].to) {
                        color = list[j].color;
                    }
                }
                if (stops.length && stops[stops.length - 1][1] === color) {
                    stops[stops.length - 1][0] = edges[i];
                } else {
                    stops.push([edges[i], color]);
                }
            }
            return stops.length ? stops : [[1, 'rgba(0,0,0,0)']];
        }

        function gaugeFill(color) {
            return new echarts.graphic.LinearGradient(0, 0, 0, 1, [
                {offset: 0, color: SnapChart.colorWithOpacity(color, 1)},
                {offset: 1, color: SnapChart.colorWithOpacity(color, 0.15)}
            ]);
        }

        // Threshold legend (Highcharts labels.items HTML) -> plain text lines, same text and colours.
        function gaugeThresholdLegend() {
            if (!(labelsObj && labelsObj.items && labelsObj.items.length && labelsObj.items[0].html) || typeof $ !== 'function') {
                return null;
            }
            var children = [], y = 0;
            $('<div>' + labelsObj.items[0].html + '</div>').children('div').each(function () {
                var size = parseFloat(this.style.fontSize) || 10;
                children.push({type: 'text', x: 0, y: y, silent: true,
                               style: {text: $(this).text(), fill: this.style.color || '#000000', font: size + 'px "Lucida Grande", "Lucida Sans Unicode", Arial, Helvetica, sans-serif'}});
                y += size * 1.2;  // F10: Highcharts line height
            });
            return children.length ? {type: 'group', left: 0, top: 14, children: children} : null;  // F10: like Highcharts labels.items
        }

        // F21: min/max labels like Highcharts: text centred at radius - 12 px (labels.distance), baseline 12 px
        // (labels.y) below the centre line; 11 px Montserrat, line 14 px (fontMetrics: baseline 11 px below the top).
        function gaugeHcScaleLabels(cx, cy, r, min, max) {
            var text = function (v) {  // Highcharts defaultLabelFormatter: thousands separated by a space from 10000
                var s = String(v);
                return Math.abs(v) >= 10000 ? s.replace(/^(-?\d+)/, function (n) { return n.replace(/\B(?=(\d{3})+$)/g, ' '); }) : s;
            };
            return [min, max].map(function (v, i) {
                return {type: 'text', id: 'snapHcGaugeLabel' + i, silent: true, z: 5, x: cx + (i ? 1 : -1) * (r - 12), y: cy + 12 - 10,
                        style: {text: text(v), fill: chartLabelsFontColor || '#666666', font: '11px Montserrat', align: 'center', verticalAlign: 'top', lineHeight: 14}};
            });
        }

        // ECharts options from the same values as Highcharts (shownValue, minGauge, maxGauge, chartColor, udm, yObj.plotBands).
        function buildEChartsOptions(width, height) {
            var option = SnapChart.echartsBaseOptions({fontFamily: 'Montserrat'});
            var min = parseFloat(minGauge), max = parseFloat(maxGauge);
            if (isNaN(min)) { min = 0; }
            if (isNaN(max) || max <= min) { max = min + 1; }
            width = width || 232;
            height = height || 207;
            // Highcharts pane: half circle -90..90, centre at 50%/85%, band from 60% to 100% of the radius
            var cx = width / 2, cy = 10 + 0.85 * (height - 25);  // F10: Highcharts plot area, centre 50%/85%
            var r = Math.max(20, Math.min(width - 20, height - 25) / 2);  // F10: pane size 100%
            var band = 0.4 * r;
            var valueSize = parseFloat(fontSize) || 24;
            var unitSize = Math.floor(valueSize - valueSize * 0.5);
            option.tooltip.trigger = 'item';
            option.tooltip.snapHcTip = {hcFont: true, color: '#999999'};  // F41
            option.tooltip.formatter = function () {
                return '<div>Last Date and Time: ' + dateTime + '</div>';
            };
            option.series = [
                {   // pane background: white arc with a grey border
                    type: 'pie', silent: true, z: 0, center: [cx, cy], radius: [r - band, r], startAngle: 180, endAngle: 0,
                    label: {show: false}, labelLine: {show: false}, tooltip: {show: false}, emphasis: {disabled: true},
                    data: [{value: 1, itemStyle: {color: '#FFFFFF', borderColor: '#CCCCCC', borderWidth: 1}}]
                },
                {
                    type: 'gauge', z: 3, emphasis: {disabled: true}, center: [cx, cy], radius: r, startAngle: 180, endAngle: 0,
                    min: min, max: max, splitNumber: 1,  // tickPositioner: [min, max]
                    progress: {show: true, width: band, itemStyle: {color: gaugeFill(chartColor)}},
                    axisLine: {show: false, lineStyle: {width: band}},
                    splitLine: {show: false}, axisTick: {show: false}, pointer: {show: false}, anchor: {show: false},
                    axisLabel: {show: false, distance: -band * 0.3, padding: [35, 0, 0, 0], color: chartLabelsFontColor || '#666666',  // F10
                                fontFamily: 'Montserrat', fontSize: 11},  // F21: drawn as graphic texts (gaugeHcScaleLabels)
                    title: {show: false},
                    detail: {offsetCenter: [0, -(1.555 * valueSize - 7.5)], valueAnimation: false,  // F10: like Highcharts
                             formatter: function (v) { return '{v|' + v + '}{u| ' + (udm === null || udm === undefined ? '' : udm) + '}'; },
                             rich: {v: {fontSize: valueSize, fontFamily: 'Montserrat', color: '#000000'},
                                    u: {fontSize: unitSize, fontFamily: 'Montserrat', color: '#000000', padding: [Math.round(unitSize * 0.6), 0, 0, 0]}}},
                    data: [{value: shownValue}]
                }
            ];
            var bands = (yObj && yObj.plotBands) ? yObj.plotBands : null;
            if (bands && bands.length) {
                // threshold bands: thin ring outside the gauge (plotBands innerRadius 100%, outerRadius 105%)
                option.series.push({
                    type: 'gauge', z: 2, silent: true, emphasis: {disabled: true}, center: [cx, cy], radius: r * 1.05, startAngle: 180, endAngle: 0, min: min, max: max,
                    axisLine: {lineStyle: {width: r * 0.05, color: gaugeBandStops(min, max, bands)}},
                    splitLine: {show: false}, axisTick: {show: false}, axisLabel: {show: false}, pointer: {show: false},
                    anchor: {show: false}, title: {show: false}, detail: {show: false}, tooltip: {show: false}, data: []
                });
            }
            var legend = gaugeThresholdLegend();
            if (legend) {
                option.graphic = [legend];
            }
            option.graphic = (option.graphic || []).concat(gaugeHcScaleLabels(cx, cy, r, min, max));  // F21
            return option;
        }

        // Context menu restyle (SnapChart.ctxMenuRestyle): chart colour = the fill; labels colour.
        function gaugeRestyle(chart, change) {
            if (!change) {
                return;
            }
            if (change.chartColor) {
                chartColor = change.chartColor;
                chart.setOption({series: [{}, {progress: {itemStyle: {color: gaugeFill(change.chartColor)}}}]});
            }
            if (change.chartLabelsColor) {
                chart.setOption({series: [{}, {axisLabel: {color: change.chartLabelsColor}}],
                                 graphic: [{id: 'snapHcGaugeLabel0', style: {fill: change.chartLabelsColor}}, {id: 'snapHcGaugeLabel1', style: {fill: change.chartLabelsColor}}]});  // F21
            }
        }

        // Dispatcher: drawHighcharts is the original Highcharts code, run only when the widget uses Highcharts.
        function gaugeDrawChart(drawHighcharts) {
            var lib = gaugeChartLibrary();
            var containerSel = '#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartContainer';
            if (lib === 'echarts') {
                chart = null;
                var box = $(containerSel);
                var handle = SnapChart.create('echarts', containerSel, buildEChartsOptions(box.width(), box.height()));
                if (handle) {
                    box.off('snapChartRestyle').on('snapChartRestyle', function (e, change) {
                        gaugeRestyle(handle.chart, change);
                    });
                    // like chart.events.load in Highcharts: lets the context menu bind its colour picker
                    $('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartColorMenuItem').trigger('chartCreated');
                }
            } else if (lib === 'highcharts') {
                if (window.echarts && echarts.getInstanceByDom($(containerSel)[0])) {
                    SnapChart.dispose(containerSel);
                }
                $(containerSel).off('snapChartRestyle');
                drawHighcharts();
            } else {
                SnapChart.showNotAvailable(containerSel);
            }
        }
        // --- end patches-echarts ---

        //Definizioni di funzione specifiche del widget
        function populateWidget()
        {
            if (styleParameters) {
                if (styleParameters['setDecimalPlaces'] != null) {
                    if (styleParameters['setDecimalPlaces'] != "") {
                        decPlaces = parseInt(styleParameters['setDecimalPlaces']);
                    }
                } else {
                    decPlaces = 1;
                }
            } else {
                decPlaces = 1;
            }
            if(metricData !== null)
            {
                if(metricData.data[0] !== 'undefined')
                {
                    if(metricData.data.length > 0)
                    {
                        //Inizio eventuale codice ad hoc basato sui dati della metrica
                        metricType = metricData.data[0].commit.author.metricType;
                        hasNegativeValues = parseInt(metricData.data[0].commit.author.hasNegativeValues);

                        if(pattern.test(metricType))
                        {
                            minGauge = 0;
                            maxGauge = parseInt(metricType.substring(12));
                            if(metricData.data[0].commit.author.quant_perc1 !== null)
                            {
                                shownValue = parseFloat(parseFloat(metricData.data[0].commit.author.quant_perc1).toFixed(decPlaces));
                            }
                        }
                        else
                        {
                            switch(metricType)
                            {
                                case "Intero":
                                    if(metricData.data[0].commit.author.value_num !== null)
                                    {
                                        shownValue = parseInt(metricData.data[0].commit.author.value_num);
                                    }
                                    
                                    if(fromGisExternalContent)
                                    {
                                        if(shownValue >= 0)
                                        {
                                           minGauge = 0;
                                        }
                                        else
                                        {
                                           minGauge = Math.floor(shownValue*1.4);
                                        }

                                        maxGauge = Math.floor(Math.abs(shownValue*1.7));
                                    }
                                    else
                                    {
                                        if(hasNegativeValues === 0)
                                        {
                                           minGauge = 0;
                                        }
                                        else
                                        {
                                           minGauge = Math.floor(shownValue - (Math.random() * 25) - 10);
                                        }

                                        if(minGauge > 0)
                                        {
                                           minGauge = 0;
                                        }

                                        maxGauge = Math.floor(shownValue + (Math.random() * 25) + 10); 
                                    }
                                    if (udm == null) {
                                        udm = "";
                                    }
                                    break;

                                case "Float":
                                    if(metricData.data[0].commit.author.value_num !== null)
                                    {
                                        shownValue = parseFloat(parseFloat(metricData.data[0].commit.author.value_num).toFixed(decPlaces));
                                    }
                                    
                                    if(fromGisExternalContent)
                                    {
                                        if(shownValue >= 0)
                                        {
                                           minGauge = 0;
                                        }
                                        else
                                        {
                                           minGauge = Math.floor(shownValue*1.4);
                                        }

                                        maxGauge = Math.floor(Math.abs(shownValue*1.7));
                                    }
                                    else
                                    {
                                        if(hasNegativeValues === 0)
                                        {
                                           minGauge = 0;
                                        }
                                        else
                                        {
                                           minGauge = Math.floor(shownValue - (Math.random() * 25) - 10);
                                        }

                                        if(minGauge > 0)
                                        {
                                           minGauge = 0;
                                        }

                                        maxGauge = Math.floor(shownValue + (Math.random() * 25) + 10); 
                                    }
                                    if (udm == null) {
                                        udm = "";
                                    }
                                    break;

                                case "Percentuale":
                                    minGauge = 0;
                                    maxGauge = 100;
                                    udm = "%";
                                    if(metricData.data[0].commit.author.value_perc1 !== null)
                                    {
                                        shownValue = parseFloat(parseFloat(metricData.data[0].commit.author.value_perc1).toFixed(decPlaces));
                                        if(shownValue > 100)
                                        {
                                            shownValue = 100;
                                        }
                                    }
                                    break;
                                    
                                default:
                                    break;
                            }
                        }

                        // Set max value as in more options
                        if (styleParameters) {
                            if (styleParameters['setMaxValue'] != null) {
                                if (styleParameters['setMaxValue'] != "") {
                                    maxGauge = parseFloat(styleParameters['setMaxValue']);
                                }
                            }
                            if (styleParameters['setMinValue'] != null) {
                                if (styleParameters['setMinValue'] != "") {
                                    minGauge = parseFloat(styleParameters['setMinValue']);
                                }
                            }
                        }

                        //Non cancellare - Da recuperare quando riabilitiamo e aggiorniamo il blink in caso d'allarme
                        /*if((threshold === null) || (thresholdEval === null))
                        {
                            //In questo caso non mostriamo soglia d'allarme.
                            threshold = minGauge;
                            stopsArray = [
                                [0.0, areaColors[0]]  
                            ];
                        }
                        else
                        {
                            delta = Math.abs(shownValue - threshold);
                            //Distinguiamo in base all'operatore di confronto
                            switch(thresholdEval)
                            {
                               //Allarme attivo se il valore attuale è sotto la soglia
                               case '<':
                                   if(shownValue < threshold)
                                   {
                                      //Allarme
                                      stopsArray = [
                                           [0.0, areaColors[2]]
                                      ];
                                      alarmSet = true;
                                   }
                                   else
                                   {
                                        //Green
                                        stopsArray = [
                                            [0.0, areaColors[0]]
                                        ];
                                   }
                                   plotBandSet = [{
                                       color: 'yellow', 
                                       from: 0, 
                                       to: threshold, 
                                       innerRadius: "100%",
                                       outerRadius: "110%",
                                   }];
                                   break;

                               //Allarme attivo se il valore attuale è sopra la soglia
                               case '>':
                                   if(shownValue > threshold)
                                   {
                                      //Allarme
                                      stopsArray = [
                                           [0.0, areaColors[2]]
                                      ];
                                      alarmSet = true;
                                   }
                                   else
                                   {
                                        stopsArray = [
                                            [0.0, areaColors[0]]
                                        ];
                                   }

                                   plotBandSet = [{
                                       color: 'yellow', 
                                       from: threshold, 
                                       to: maxGauge, 
                                       innerRadius: "100%",
                                       outerRadius: "110%",
                                   }];
                                   break;

                               //Allarme attivo se il valore attuale è uguale alla soglia (errore sui float = 0.01%)
                               case '=':
                                   deltaPerc = ((delta / threshold)*100);
                                   if(deltaPerc < 0.01)
                                   {
                                       //Allarme
                                       alarmSet = true;
                                       stopsArray = [
                                               [0.0, areaColors[2]]
                                           ];   
                                   }
                                   else
                                   {
                                      stopsArray = [
                                               [0.0, areaColors[0]]
                                           ]; 
                                   }

                                   var increment = parseInt(threshold*0.03);
                                   var fromVal = threshold-increment;
                                   var toVal = parseInt(threshold) + increment;

                                   plotBandSet = [{
                                       color: 'yellow',
                                       from: fromVal,
                                       to: toVal,
                                       innerRadius: "100%",
                                       outerRadius: "110%",
                                   }];
                                   break;    

                               //Non gestiamo altri operatori 
                               default:
                                   threshold = 0;
                                   stopsArray = [
                                               [0.0, areaColors[0]]
                                           ];
                                   break;
                            }
                        }*/

                        paneObj = {
                            center: ['50%', '85%'],
                            size: '100%',
                            startAngle: -90,
                            endAngle: 90,
                            background: {
                                backgroundColor: 'transparent',
                                innerRadius: '60%',
                                outerRadius: '100%',
                                shape: 'arc'
                            }
                        };

                       yObj =  {
                         /*  title: {
                               //    text: null
                               text: udm
                           },*/
                           stops: [
                             [minGauge, {
                                linearGradient: {
                                  x1: 0,
                                  x2: 0,
                                  y1: 0,
                                  y2: 1
                                },
                                stops: [
                                  [0, (window.SnapChart && SnapChart.colorWithOpacity ? SnapChart.colorWithOpacity(chartColor, 1) : Highcharts.Color(chartColor).setOpacity(1).get('rgba'))],  // patches-echarts
                                  [1, (window.SnapChart && SnapChart.colorWithOpacity ? SnapChart.colorWithOpacity(chartColor, 0.15) : Highcharts.Color(chartColor).setOpacity(0.15).get('rgba'))]
                                ]}]
                           ],
                           lineWidth: 0,
                           tickInterval: 10,
                           minorTickInterval: 2.5,
                           tickWidth: 0,
                           minorTickWidth: 0,
                           title: null,
                           labels: {
                             y: 12,
                             distance: -12,
                             style: {
                                fontFamily: 'Montserrat'
                             }
                           },
                           min: minGauge,
                           max: maxGauge,
                           plotBands: null,
                           title: null
                      };

                       if (scaleFactor == null) {
                           var labelFontSize = 12 * (widgetHeight / 7);
                       } else {
                           var labelFontSize = (12 * (widgetHeight / 7)) / 3;
                       }
                           
                        //Costruzione degli stop e delle plot lines delle soglie
                        if((thresholdObject !== null) && (thresholdObject !== 'undefined'))
                        {
                           plotBands = [];
                           
                           labelsObj = {
                             items: []
                           };
                           
                           var op, op1, op2 = null;
                           
                           var labelsDiv = $('<div ></div>'); 
                           labelsObj.style = {
                              top: "0px"
                           };
                           
                           for(var i = 0; i < thresholdObject.length; i++) 
                           {
                              labelObj = {};
                              var labelDiv = null;
                              plotBandObj = null;//Va resettato ad ogni iterazione, per evitare di inserire bande colorate fuori scala e rovinare il widget
                              
                              //Semiretta sinistra
                              if(((thresholdObject[i].op === "less")||(thresholdObject[i].op === "lessEqual"))&&(parseFloat(thresholdObject[i].thr1) >= minGauge))
                              {
                                 if(thresholdObject[i].op === "less")
                                 {
                                    op = "<";
                                 }
                                 else
                                 {
                                    op = "<=";
                                 }
                                 
                                 if(thresholdObject[i].thr1 >= maxGauge)
                                 {
                                    plotBandObj  = {
                                       color: thresholdObject[i].color, 
                                       from: minGauge, 
                                       to: maxGauge, 
                                       innerRadius: "100%",
                                       outerRadius: "105%"
                                   };
                                 }
                                 else
                                 {
                                    plotBandObj  = {
                                       color: thresholdObject[i].color, 
                                       from: minGauge, 
                                       to: thresholdObject[i].thr1, 
                                       innerRadius: "100%",
                                       outerRadius: "105%"
                                   };
                                 }
                                 
                                 labelDiv = $('<div style="font-size: ' + labelFontSize + 'px; color: ' + thresholdObject[i].color + '">' + thresholdObject[i].desc + " " + op + " " + thresholdObject[i].thr1 + '</div><br>');
                              }
                              
                              //Semiretta destra
                              if(((thresholdObject[i].op === "greater")||(thresholdObject[i].op === "greaterEqual"))&&(parseFloat(thresholdObject[i].thr1) <= maxGauge))
                              {
                                 if(thresholdObject[i].op === "greater")
                                 {
                                    op = ">";
                                 }
                                 else
                                 {
                                    op = ">=";
                                 }
                                 
                                 if(thresholdObject[i].thr1 <= minGauge)
                                 {
                                    plotBandObj  = {
                                       color: thresholdObject[i].color, 
                                       from: minGauge, 
                                       to: maxGauge, 
                                       innerRadius: "100%",
                                       outerRadius: "105%"
                                    };
                                 }
                                 else
                                 {
                                    plotBandObj  = {
                                       color: thresholdObject[i].color, 
                                       from: thresholdObject[i].thr1, 
                                       to: maxGauge, 
                                       innerRadius: "100%",
                                       outerRadius: "105%"
                                   };
                                 }
                                 
                                 labelDiv = $('<div style="font-size: ' + labelFontSize + 'px; color: ' + thresholdObject[i].color + '">' + thresholdObject[i].desc + " " + op + " " + thresholdObject[i].thr1 + '</div><br>');
                              }
                              
                              if((thresholdObject[i].op === "equal")&&(parseFloat(thresholdObject[i].thr1) <= maxGauge)&&(parseFloat(thresholdObject[i].thr1) >= minGauge))
                              {
                                 op = "=";
                                 
                                 var minLine = parseFloat(thresholdObject[i].thr1) - Math.abs(maxGauge - minGauge)*0.0025;
                                 var maxLine = parseFloat(thresholdObject[i].thr1) + Math.abs(maxGauge - minGauge)*0.0025;       
                                 
                                 plotBandObj  = {
                                    color: thresholdObject[i].color, 
                                    from: minLine, 
                                    to: maxLine, 
                                    innerRadius: "100%",
                                    outerRadius: "105%"
                                 };
                                 
                                 labelDiv = $('<div style="font-size: ' + labelFontSize + 'px; color: ' + thresholdObject[i].color + '">' + thresholdObject[i].desc + " " + op + " " + thresholdObject[i].thr1 + '</div><br>');
                              }
                              
                              if((thresholdObject[i].op === "notEqual")&&(parseFloat(thresholdObject[i].thr1) <= maxGauge)&&(parseFloat(thresholdObject[i].thr1) >= minGauge))
                              {
                                 op = "!=";
                                 
                                 var minLine = parseFloat(thresholdObject[i].thr1) - Math.abs(maxGauge - minGauge)*0.0025;
                                 var maxLine = parseFloat(thresholdObject[i].thr1) + Math.abs(maxGauge - minGauge)*0.0025;       
                                 
                                 plotBandObj  = {
                                    color: thresholdObject[i].color, 
                                    from: minLine, 
                                    to: maxLine, 
                                    innerRadius: "100%",
                                    outerRadius: "105%"
                                 };
                                 
                                 labelDiv = $('<div style="font-size: ' + labelFontSize + 'px; color: ' + thresholdObject[i].color + '">' + thresholdObject[i].desc + " " + op + " " + thresholdObject[i].thr1 + '</div><br>');
                              }
                              
                              //Intervallo bi-limitato
                              if(((thresholdObject[i].op === "intervalOpen")||(thresholdObject[i].op === "intervalClosed")||(thresholdObject[i].op === "intervalLeftOpen")||(thresholdObject[i].op === "intervalRightOpen"))&&(!((parseFloat(thresholdObject[i].thr1) <= minGauge)&&(parseFloat(thresholdObject[i].thr2) <= minGauge)))&&(!((parseFloat(thresholdObject[i].thr1) >= maxGauge)&&(parseFloat(thresholdObject[i].thr2) >= maxGauge))))
                              {
                                 switch(thresholdObject[i].op)
                                 {
                                    case "intervalOpen":
                                       op1 = "<"; //Alla rovescia rispetto al normale per mostrarlo correttamente nelle label
                                       op2 = "<";
                                       break;

                                    case "intervalClosed":
                                       op1 = "<="; //Alla rovescia rispetto al normale per mostrarlo correttamente nelle label
                                       op2 = "<=";
                                       break;

                                    case "intervalLeftOpen":
                                       op1 = "<"; //Alla rovescia rispetto al normale per mostrarlo correttamente nelle label
                                       op2 = "<=";
                                       break;

                                    case "intervalRightOpen":
                                       op1 = "<="; //Alla rovescia rispetto al normale per mostrarlo correttamente nelle label
                                       op2 = "<";
                                       break;   
                                 }
                                 
                                 
                                 //Sforamento inferiore
                                 if((parseFloat(thresholdObject[i].thr1) <= minGauge)&&(parseFloat(thresholdObject[i].max) < maxGauge))
                                 {
                                    plotBandObj  = {
                                       color: thresholdObject[i].color, 
                                       from: minGauge, 
                                       to: thresholdObject[i].thr2, 
                                       innerRadius: "100%",
                                       outerRadius: "105%"
                                   };
                                 }
                                 
                                 //Sforamento superiore
                                 if((parseFloat(thresholdObject[i].thr2) >= maxGauge)&&(parseFloat(thresholdObject[i].thr1) >= minGauge))
                                 {
                                    plotBandObj  = {
                                       color: thresholdObject[i].color, 
                                       from: thresholdObject[i].thr1, 
                                       to: maxGauge, 
                                       innerRadius: "100%",
                                       outerRadius: "105%"
                                   };
                                 }
                                 
                                 //Sforamento da ambo i lati
                                 if((parseFloat(thresholdObject[i].thr2) >= maxGauge)&&(parseFloat(thresholdObject[i].thr1) <= minGauge))
                                 {
                                    plotBandObj  = {
                                       color: thresholdObject[i].color, 
                                       from: minGauge, 
                                       to: maxGauge, 
                                       innerRadius: "100%",
                                       outerRadius: "105%"
                                   };
                                 }
                                 
                                 //Nessun sforamento
                                 if((parseFloat(thresholdObject[i].thr2) < maxGauge)&&(parseFloat(thresholdObject[i].thr1) > minGauge))
                                 {
                                    plotBandObj  = {
                                       color: thresholdObject[i].color, 
                                       from: thresholdObject[i].thr1, 
                                       to: thresholdObject[i].thr2, 
                                       innerRadius: "100%",
                                       outerRadius: "105%"
                                   };
                                 }
                                 
                                 labelDiv = $('<div style="font-size: ' + labelFontSize + 'px; color: ' + thresholdObject[i].color + '">' + thresholdObject[i].thr1 + " " + op1 + " " + thresholdObject[i].desc + " " + op2 + " " + thresholdObject[i].thr2 + '</div><br>');
                                 //In tutti gli altri casi (cioé con la banda interamente sopra il massimo o interamente sotto il minimo) non disegnamo banda colorata.
                              }
                              
                              if(plotBandObj !== null)
                              {
                                 plotBands.push(plotBandObj);
                              }
                              
                              labelsDiv.append(labelDiv);
                           }
                           
                           labelObj.html = labelsDiv.html();
                           labelsObj.items.push(labelObj);
                           yObj.plotBands = plotBands;
                        }
                        else
                        {
                           labelsObj = {
                             items: null
                           };
                        }
                        
                        var dataLabelFontSize; 
                                                    
                        dataLabelFontSize = fontSize;                            
                        
                      //  var dataLabelUdmFontSize = dataLabelFontSize - 3;
                        var dataLabelUdmFontSize = Math.floor(dataLabelFontSize - dataLabelFontSize * .5);
                        
                        solidGaugeObj = {
                           dataLabels: {
                               y: 0,
                               borderWidth: 0,
                               useHTML: false
                           }
                        };

                        seriesObj = [{
                            data: [shownValue],
                            dataLabels: {
                                format: '<div style="text-align:center;"><span style="font-size:' + dataLabelFontSize + 'px;color:' +
                                    ((window.Highcharts && Highcharts.theme && Highcharts.theme.contrastTextColor) || 'black') + '; font-family: \'Montserrat\'">{y}</span>' +
                                       '<span style="font-size:' + dataLabelUdmFontSize + 'px;color:black; display:inline; font-family: \'Montserrat\'"> ' + udm + '</span></div>'
                            }
                        }];

                        //Creazione oggetto gaugeOptions per settare l'aspetto del diagramma.
                        var gaugeOptions = {
                            chart: {
                               backgroundColor: 'transparent',
                               type: 'solidgauge'
                            },
                            title: null,
                            pane: paneObj,
                            tooltip: {
                               enabled: true
                            },
                            xAxis: {

                            }, 
                            yAxis: yObj,
                            plotOptions: {
                               solidgauge: solidGaugeObj
                            },
                            labels: labelsObj        
                        };

                        if(firstLoad !== false)
                        {
                            showWidgetContent(widgetName);
                        }
                        else
                        {
                            elToEmpty.empty();    
                        }
                        
                        if(metricType === "Testuale")
                        {
                            $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartContainer").hide();
                            $('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_noDataAlert').show();
                        }
                        else
                        {
                            $('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_noDataAlert').hide();
                            $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartContainer").show();
                            
                            //Disegno del diagramma
                            // patches-echarts: Highcharts code unchanged, drawn only when the widget uses Highcharts
                            gaugeDrawChart(function () {
                            chart = Highcharts.chart('<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartContainer', Highcharts.merge(gaugeOptions, {
                                yAxis: {
                                    min: minGauge,
                                    max: maxGauge,
                                    tickPosition: 'outside',
                                    tickPositioner:  function() {
                                        return [minGauge, maxGauge];
                                    }   
                                },
                                credits: {
                                    enabled: false
                                },
                                series: seriesObj,
                                tooltip: {
                                    pointFormat: '<div>Last Date and Time: ' + dateTime + '</div>'
                                },
                                exporting: {
                                    enabled: false
                                },
                                chart: {
                                    events: {
                                        load: function () {
                                            $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartColorMenuItem").trigger('chartCreated');
                                        }
                                    }
                                }
                            }));
                            });  // patches-echarts: end of the Highcharts draw function
                        }
                        
                    }
                    else
                    {
                        showWidgetContent(widgetName);
                        if(firstLoad !== false)
                        {
                           $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartContainer").hide();
                           $('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_noDataAlert').show();
                        }
                    }
                }
                else
                {   
                    showWidgetContent(widgetName);
                    if(firstLoad !== false)
                    {
                       $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartContainer").hide();
                       $('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_noDataAlert').show();
                    }
                }
                //Fine eventuale codice ad hoc basato sui dati della metrica
            }
            else
            {
                showWidgetContent(widgetName);
                if(firstLoad !== false)
                {
                   $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartContainer").hide();
                   $('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_noDataAlert').show();
                }
            } 
        }
        
        function resizeWidget()
        {
            setWidgetLayout(hostFile, widgetName, widgetContentColor, widgetHeaderColor, widgetHeaderFontColor, showHeader, headerHeight, hasTimer);
            var bodyHeight = parseInt($("#" + widgetName + "_div").prop("offsetHeight") - widgetHeaderHeight);
            $("#" + widgetName + "_loading").css("height", bodyHeight + "px");
            $("#" + widgetName + "_content").css("height", bodyHeight + "px");
        }

        function loadData() {

            if (rowParameters != null && rowParameters != '') {   // chiedere a Piero se rafforzare con && nrMetricType != null
                if (IsJsonString(rowParameters)) {
                    if (JSON.parse(rowParameters).metricHighLevelType == "Sensor") {
                        sm_based = "yes";
                    } else if (JSON.parse(rowParameters).metricHighLevelType == "MyKPI") {
                        sm_based = "myKPI";
                    }
                    sm_field = JSON.parse(rowParameters).metricType;
                }
            }

            if(fromGisExternalContent)
            {
                urlToCall = "<?= $superServiceMapProxy; ?>api/v1/?serviceUri=" + encodeServiceUri(fromGisExternalContentServiceUri) + "&format=json";

                $.ajax({
                    url: urlToCall,
                    type: "GET",
                    data: {},
                    async: true,
                    dataType: 'json',
                    success: function(geoJsonServiceData)
                    {
                        $('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_infoButtonDiv a.info_source').hide();
                        $('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_infoButtonDiv i.gisDriverPin').show();

                        $('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_infoButtonDiv i.gisDriverPin').off('click');
                        $('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_infoButtonDiv i.gisDriverPin').click(function(){
                            if($(this).attr('data-onMap') === 'false')
                            {
                                if(fromGisMapRef.hasLayer(fromGisMarker))
                                {
                                    fromGisMarker.fire('click');
                                }
                                else
                                {
                                    fromGisMapRef.addLayer(fromGisMarker);
                                    fromGisMarker.fire('click');
                                }
                                $(this).attr('data-onMap', 'true');
                                $(this).html('near_me');
                                $(this).css('color', 'white');
                                $(this).css('text-shadow', '2px 2px 4px black');
                            }
                            else
                            {
                                fromGisMapRef.removeLayer(fromGisMarker);
                                $(this).attr('data-onMap', 'false');
                                $(this).html('navigation');
                                $(this).css('color', '#337ab7');
                                $(this).css('text-shadow', 'none');
                            }
                        });

                        metricData = {
                            "data":[
                                {
                                    "commit":{
                                        "author":{
                                            "IdMetric_data": fromGisExternalContentField,
                                            "computationDate": null,
                                            "value_num":null,
                                            "value_perc1": null,
                                            "value_perc2": null,
                                            "value_perc3": null,
                                            "value_text": null,
                                            "quant_perc1": null,
                                            "quant_perc2": null,
                                            "quant_perc3": null,
                                            "tot_perc1": null,
                                            "tot_perc2": null,
                                            "tot_perc3": null,
                                            "series": null,
                                            "descrip": fromGisExternalContentField,
                                            "metricType": null,
                                            "threshold":null,
                                            "thresholdEval":null,
                                            "field1Desc": null,
                                            "field2Desc": null,
                                            "field3Desc": null,
                                            "hasNegativeValues": "1"
                                        }
                                    }
                                }
                            ]
                        };

                        var fatherNode = null;
                        if(geoJsonServiceData.hasOwnProperty("BusStop"))
                        {
                            fatherNode = geoJsonServiceData.BusStop;
                        }
                        else
                        {
                            if(geoJsonServiceData.hasOwnProperty("Sensor"))
                            {
                                fatherNode = geoJsonServiceData.Sensor;
                            }
                            else
                            {
                                //Prevedi anche la gestione del caso in cui non c'è nessuna di queste tre, sennò il widget rimane appeso.
                                fatherNode = geoJsonServiceData.Service;
                            }
                        }

                        var serviceProperties = fatherNode.features[0].properties;
                        var underscoreIndex = serviceProperties.serviceType.indexOf("_");
                        var serviceClass = serviceProperties.serviceType.substr(0, underscoreIndex);
                        var serviceSubclass = serviceProperties.serviceType.substr(underscoreIndex);
                        serviceSubclass = serviceSubclass.replace(/_/g, " ");

                        var numberPattern = /^-?\d*\.?\d+$/;
                        var integerPattern = /^[+\-]?\d+$/;

                        if(numberPattern.test(geoJsonServiceData.realtime.results.bindings[0][fromGisExternalContentField].value))
                        {
                            if(integerPattern.test(geoJsonServiceData.realtime.results.bindings[0][fromGisExternalContentField].value))
                            {
                                metricData.data[0].commit.author.value_num = geoJsonServiceData.realtime.results.bindings[0][fromGisExternalContentField].value;
                                metricData.data[0].commit.author.metricType = "Intero";
                            }
                            else
                            {
                                metricData.data[0].commit.author.value_num = geoJsonServiceData.realtime.results.bindings[0][fromGisExternalContentField].value;
                                metricData.data[0].commit.author.metricType = "Float";
                            }
                        }
                        else
                        {
                            metricData.data[0].commit.author.value_text = geoJsonServiceData.realtime.results.bindings[0][fromGisExternalContentField].value;
                            metricData.data[0].commit.author.metricType = "Testuale";
                        }
                    },
                    error: function(errorData)
                    {
                        console.log("Error in data retrieval");
                        console.log(JSON.stringify(errorData));
                    },
                    complete: function()
                    {
                        populateWidget();
                    }
                });
            }
            else
            {
                $('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_infoButtonDiv i.gisDriverPin').hide();
                $('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_infoButtonDiv a.info_source').show();

                if (rowParameters != null && rowParameters != '') {
                    if (IsJsonString(rowParameters)) {
                        if ((JSON.parse(rowParameters).metricId != null)) {
                            rowParametersUrl = encodeServiceUri(JSON.parse(rowParameters).metricId);
                        } else {
                            rowParametersUrl = encodeServiceUri(rowParameters);
                        }
                    } else {
                        rowParametersUrl = encodeServiceUri(rowParameters);
                    }
                } else {
                    rowParametersUrl = encodeServiceUri(rowParameters);
                }

                switch(sm_based)
                {
                    case 'yes':
                        $.ajax({
                            url: "<?= $superServiceMapProxy?>"+rowParametersUrl,
                            //   url: rowParametersUrl,
                            type: "GET",
                            data: {},
                            async: true,
                            dataType: 'json',
                            success: function (data)
                            {
                                if (data.Service) {
                                    var originalMetricType = data.Service.features[0].properties.realtimeAttributes[sm_field].data_type;
                                    udm = data.Service.features[0].properties.realtimeAttributes[sm_field].value_unit;
                                } else if (data.Sensor) {
                                    var originalMetricType = data.Sensor.features[0].properties.realtimeAttributes[sm_field].data_type;
                                    udm = data.Sensor.features[0].properties.realtimeAttributes[sm_field].value_unit;
                                }
                                if (udmFromUserOptions != null) {
                                    udm = udmFromUserOptions;
                                }
                                if (data.realtime.results.bindings[0].measuredTime != null) {
                                    dateTime = data.realtime.results.bindings[0].measuredTime.value;
                                } else {
                                    dateTime = "n.a.";
                                }

                                metricData = {
                                    data:[
                                        {
                                            commit:{
                                                author:{
                                                    IdMetric_data: sm_field,
                                                    computationDate: null,
                                                    value_num:null,
                                                    value_perc1: null,
                                                    value_perc2: null,
                                                    value_perc3: null,
                                                    value_text: null,
                                                    quant_perc1: null,
                                                    quant_perc2: null,
                                                    quant_perc3: null,
                                                    tot_perc1: null,
                                                    tot_perc2: null,
                                                    tot_perc3: null,
                                                    series: null,
                                                    descrip: sm_field,
                                                    metricType: null,
                                                    threshold:null,
                                                    thresholdEval:null,
                                                    field1Desc: null,
                                                    field2Desc: null,
                                                    field3Desc: null,
                                                    hasNegativeValues: "1"
                                                }
                                            }
                                        }
                                    ]
                                };

                                switch(originalMetricType)
                                {
                                    case "float":
                                        metricData.data[0].commit.author.metricType = "Float";
                                        metricData.data[0].commit.author.value_num = parseFloat(data.realtime.results.bindings[0][sm_field].value);
                                        break;

                                    case "integer":
                                        metricData.data[0].commit.author.metricType = "Intero";
                                        metricData.data[0].commit.author.value_num = parseInt(data.realtime.results.bindings[0][sm_field].value);
                                        break;

                                    default:
                                        metricData.data[0].commit.author.metricType = "Testuale";
                                        metricData.data[0].commit.author.value_text = data.realtime.results.bindings[0][sm_field].value;
                                        break;
                                }

                                $("#" + widgetName + "_loading").css("display", "none");
                                $("#" + widgetName + "_content").css("display", "block");
                                populateWidget();
                            },
                            error: function(errorData)
                            {
                                metricData = null;
                                console.log("Error in data retrieval");
                                console.log(JSON.stringify(errorData));
                                if(firstLoad !== false)
                                {
                                    $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartContainer").hide();
                                    $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_loading").hide();
                                    $('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_noDataAlert').show();
                                }
                            }
                        });
                        break;

                    case 'no':
                        $.ajax({
                            url: getMetricDataUrl,
                            type: "GET",
                            data: {"IdMisura": ["<?= escapeForJS($_REQUEST['id_metric']) ?>"]},
                            async: true,
                            dataType: 'json',
                            success: function (data)
                            {
                                metricData = data;
                                needWebSocket = metricData.data[0].needWebSocket;
                                $("#" + widgetName + "_loading").css("display", "none");
                                $("#" + widgetName + "_content").css("display", "block");
                                if(data.data[0].commit.author != null) {
                                    if (data.data[0].commit.author.computationDate != null) {
                                        dateTime = data.data[0].commit.author.computationDate;
                                    } else {
                                        dateTime = "n.a.";
                                    }
                                }
                                populateWidget();
                            /*    if(needWebSocket) {
                                //    if (webSocket != null && webSocket.readyState != 1) {
                                    if (webSocket == null) {
                                        openWs();
                                    }
                                }   */
                            },
                            error: function()
                            {
                                metricData = null;
                                console.log("Error in data retrieval");
                                console.log(JSON.stringify(errorData));
                                if(firstLoad !== false)
                                {
                                    $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartContainer").hide();
                                    $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_loading").hide();
                                    $('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_noDataAlert').show();
                                }
                            }
                        });
                        break;

                    case 'myPersonalData':
                        $.ajax({
                            url: "../controllers/myPersonalDataProxy.php?variableName=" + sm_field + "&last=1",
                            type: "GET",
                            data: {},
                            async: true,
                            dataType: 'json',
                            success: function (data)
                            {
                                if(parseFloat(data[0].variableValue) !== 'NaN')
                                {
                                    originalMetricType = 'float';
                                }
                                else
                                {
                                    if(parseInt(data[0].variableValue) !== 'NaN')
                                    {
                                        originalMetricType = 'integer';
                                    }
                                    else
                                    {
                                        originalMetricType = 'string';
                                    }
                                }

                                udm = data[0].variableUnit;
                                if (dateTime == null) {
                                    dateTime = "n.a.";
                                }
                                if (udmFromUserOptions != null) {
                                    udm = udmFromUserOptions;
                                }

                                metricData = {
                                    data:[
                                        {
                                            commit:{
                                                author:{
                                                    IdMetric_data: sm_field,
                                                    computationDate: null,
                                                    value_num:null,
                                                    value_perc1: null,
                                                    value_perc2: null,
                                                    value_perc3: null,
                                                    value_text: null,
                                                    quant_perc1: null,
                                                    quant_perc2: null,
                                                    quant_perc3: null,
                                                    tot_perc1: null,
                                                    tot_perc2: null,
                                                    tot_perc3: null,
                                                    series: null,
                                                    descrip: sm_field,
                                                    metricType: null,
                                                    threshold:null,
                                                    thresholdEval:null,
                                                    field1Desc: null,
                                                    field2Desc: null,
                                                    field3Desc: null,
                                                    hasNegativeValues: "1"
                                                }
                                            }
                                        }
                                    ]
                                };

                                switch(originalMetricType)
                                {
                                    case "float":
                                        metricData.data[0].commit.author.metricType = "Float";
                                        metricData.data[0].commit.author.value_num = parseFloat(data[0].variableValue);
                                        break;

                                    case "integer":
                                        metricData.data[0].commit.author.metricType = "Intero";
                                        metricData.data[0].commit.author.value_num = parseInt(data[0].variableValue);
                                        break;

                                    default:
                                        metricData.data[0].commit.author.metricType = "Testuale";
                                        metricData.data[0].commit.author.value_text = data[0].variableValue;
                                        break;
                                }

                                $("#" + widgetName + "_loading").css("display", "none");
                                $("#" + widgetName + "_content").css("display", "block");
                                populateWidget();
                            },
                            error: function(errorData)
                            {
                                metricData = null;
                                console.log("Error in data retrieval");
                                console.log(JSON.stringify(errorData));
                                if(firstLoad !== false)
                                {
                                    $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartContainer").hide();
                                    $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_loading").hide();
                                    $('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_noDataAlert').show();
                                }
                            }
                        });
                        break;

                    case 'myKPI':
                        $.ajax({
                            url: "../controllers/myKpiProxy.php",
                            type: "GET",
                            data: {
                                myKpiId: rowParametersUrl,
                                action: "getValueUnit",
                                last: 1
                            },
                            async: true,
                            dataType: 'json',
                            success: function (data)
                            {
                                if(parseFloat(data[0].value) !== 'NaN')
                                {
                                    originalMetricType = 'float';
                                }
                                else
                                {
                                    if(parseInt(data[0].value) !== 'NaN')
                                    {
                                        originalMetricType = 'integer';
                                    }
                                    else
                                    {
                                        originalMetricType = 'string';
                                    }
                                }

                                if (data[0].variableUnit != null) {
                                    udm = data[0].variableUnit;
                                } else if (data[0].valueUnit != null) {
                                    udm = data[0].valueUnit;
                                }
                                if (data[0].dataTime != null) {
                                    dateTime = new Date(data[0].dataTime).toUTCString();
                                } else {
                                    dateTime = "n.a.";
                                }
                                if (udmFromUserOptions != null) {
                                    udm = udmFromUserOptions;
                                }

                                metricData = {
                                    data:[
                                        {
                                            commit:{
                                                author:{
                                                    IdMetric_data: sm_field,
                                                    computationDate: null,
                                                    value_num:null,
                                                    value_perc1: null,
                                                    value_perc2: null,
                                                    value_perc3: null,
                                                    value_text: null,
                                                    quant_perc1: null,
                                                    quant_perc2: null,
                                                    quant_perc3: null,
                                                    tot_perc1: null,
                                                    tot_perc2: null,
                                                    tot_perc3: null,
                                                    series: null,
                                                    descrip: sm_field,
                                                    metricType: null,
                                                    threshold:null,
                                                    thresholdEval:null,
                                                    field1Desc: null,
                                                    field2Desc: null,
                                                    field3Desc: null,
                                                    hasNegativeValues: "1"
                                                }
                                            }
                                        }
                                    ]
                                };

                                switch(originalMetricType)
                                {
                                    case "float":
                                        metricData.data[0].commit.author.metricType = "Float";
                                        metricData.data[0].commit.author.value_num = parseFloat(data[0].value);
                                        break;

                                    case "integer":
                                        metricData.data[0].commit.author.metricType = "Intero";
                                        metricData.data[0].commit.author.value_num = parseInt(data[0].value);
                                        break;

                                    default:
                                        metricData.data[0].commit.author.metricType = "Testuale";
                                        metricData.data[0].commit.author.value_text = data[0].value;
                                        break;
                                }

                                $("#" + widgetName + "_loading").css("display", "none");
                                $("#" + widgetName + "_content").css("display", "block");
                                populateWidget();
                            },
                            error: function(errorData)
                            {
                                metricData = null;
                                console.log("Error in data retrieval");
                                console.log(JSON.stringify(errorData));
                                if(firstLoad !== false)
                                {
                                    $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartContainer").hide();
                                    $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_loading").hide();
                                    $('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_noDataAlert').show();
                                }
                            }
                        });
                        break;

                }
            }

        }

        //Fine definizioni di funzione 
         $.ajax({
            url: "../controllers/getWidgetParams.php",
            type: "GET",
            data: {
                widgetName: "<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>"
            },
            async: true,
            dataType: 'json',
            success: function(widgetData) 
            {
                showTitle = widgetData.params.showTitle;
                widgetContentColor = widgetData.params.color_w;
                fontSize = widgetData.params.fontSize;
                fontColor = widgetData.params.fontColor;
                timeToReload = widgetData.params.frequency_w;
                hasTimer = widgetData.params.hasTimer;
                widgetTitle = widgetData.params.title_w;
                chartColor = widgetData.params.chartColor;
                dataLabelsFontSize = widgetData.params.dataLabelsFontSize; 
                dataLabelsFontColor = widgetData.params.dataLabelsFontColor; 
                chartLabelsFontSize = widgetData.params.chartLabelsFontSize; 
                chartLabelsFontColor = widgetData.params.chartLabelsFontColor;
                sm_based = widgetData.params.sm_based;
                rowParameters = widgetData.params.rowParameters;
                sm_field = widgetData.params.sm_field;
                appId = widgetData.params.appId;
                flowId = widgetData.params.flowId;
                nrMetricType = widgetData.params.nrMetricType;
                idMetric =  widgetData.params.id_metric;

                if (nrMetricType != null && webSocket == null) {
                    openWs(widgetName);
                }

                if (rowParameters != null && rowParameters != '') {
                    if (IsJsonString(rowParameters)) {
                        if (JSON.parse(rowParameters).metricHighLevelType == "Sensor") {
                            sm_based = "yes";
                        } else if (JSON.parse(rowParameters).metricHighLevelType == "MyKPI") {
                            sm_based = "myKPI";
                        }
                        sm_field = JSON.parse(rowParameters).metricType;
                    }
                }
                scaleFactor = widgetData.params.scaleFactor;
                udmFromUserOptions = widgetData.params.udm;
                if (udmFromUserOptions != null) {
                    var udmFromUserOptions = udmFromUserOptions.replace(/<script[^>]*>([\S\s]*?)<\/script>/gmi, '');
                    udmFromUserOptions = udmFromUserOptions.replace(/<\/?\w(?:[^"'>]|"[^"]*"|'[^']*')*>/gmi, '');
                    udmFromUserOptions = udmFromUserOptions.replace(/&deg;/g, "°");
                    udmFromUserOptions = udmFromUserOptions.replace(/&num;/g, "#");
                    udmFromUserOptions = udmFromUserOptions.replace(/&dollar;/g, "$");
                    udmFromUserOptions = udmFromUserOptions.replace(/&percnt;/g, "%");
                    udmFromUserOptions = udmFromUserOptions.replace(/&pound;/g, "£");
                    udmFromUserOptions = udmFromUserOptions.replace(/&lt;/g, "<");
                    udmFromUserOptions = udmFromUserOptions.replace(/&gt;/g, ">");
                    udmFromUserOptions = udmFromUserOptions.replace(/&agrave;/g, "à");
                    udmFromUserOptions = udmFromUserOptions.replace(/&egrave;/g, "è");
                    udmFromUserOptions = udmFromUserOptions.replace(/&eacute;/g, "é");
                    udmFromUserOptions = udmFromUserOptions.replace(/&igrave;/g, "ì");
                    udmFromUserOptions = udmFromUserOptions.replace(/&ograve;/g, "ò");
                    udmFromUserOptions = udmFromUserOptions.replace(/&ugrave;/g, "ù");
                    udmFromUserOptions = udmFromUserOptions.replace(/&micro;/g, "µ");
                    udmFromUserOptions = udmFromUserOptions.replace(/&sol;/g, "/");
                    udmFromUserOptions = udmFromUserOptions.replace(/&bsol;/g, "\\");
                    udmFromUserOptions = udmFromUserOptions.replace(/&lpar;/g, "(");
                    udmFromUserOptions = udmFromUserOptions.replace(/&rpar;/g, ")");
                    udmFromUserOptions = udmFromUserOptions.replace(/&lsqb;/g, "[");
                    udmFromUserOptions = udmFromUserOptions.replace(/&rsqb;/g, "]");
                    udmFromUserOptions = udmFromUserOptions.replace(/&lcub;/g, "{");
                    udmFromUserOptions = udmFromUserOptions.replace(/&rcub;/g, "}");
                    udmFromUserOptions = udmFromUserOptions.replace(/&Hat;/g, "^");
                }
                
                if(((embedWidget === true)&&(embedWidgetPolicy === 'auto'))||((embedWidget === true)&&(embedWidgetPolicy === 'manual')&&(showTitle === "no"))||((embedWidget === false)&&(showTitle === "no")))
                {
                    showHeader = false;
                }
                else
                {
                    showHeader = true;
                } 
                
                if(((embedWidget === true)&&(embedWidgetPolicy === 'auto'))||((embedWidget === true)&&(embedWidgetPolicy === 'manual')&&(showTitle === "no"))||((embedWidget === false)&&(showTitle === "no")))
                {
                    showHeader = false;
                }
                else
                {
                    showHeader = true;
                }  

                if((metricNameFromDriver === "undefined")||(metricNameFromDriver === undefined)||(metricNameFromDriver === "null")||(metricNameFromDriver === null))
                {
                    metricName = "<?= escapeForJS($_REQUEST['id_metric']) ?>";
                    widgetTitle = "<?= sanitizeTitle($_REQUEST['title_w']) ?>";
                    widgetHeaderColor = widgetData.params.frame_color_w;
                    widgetHeaderFontColor = widgetData.params.headerFontColor;
                }
                else
                {
                    metricName = metricNameFromDriver;
                    widgetTitleFromDriver.replace(/_/g, " ");
                    widgetTitleFromDriver.replace(/\'/g, "&apos;");
                    widgetTitle = widgetTitleFromDriver;
                    $("#" + widgetName).css("border-color", widgetHeaderColorFromDriver);
                    widgetHeaderColor = widgetHeaderColorFromDriver;
                    widgetHeaderFontColor = widgetHeaderFontColorFromDriver;
                }
                
                setWidgetLayout(hostFile, widgetName, widgetContentColor, widgetHeaderColor, widgetHeaderFontColor, showHeader, headerHeight, hasTimer);
        $('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_div').parents('li.gs_w').off('resizeWidgets');
        $('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_div').parents('li.gs_w').on('resizeWidgets', resizeWidget);
        
        if(firstLoad === false)
        {
            showWidgetContent(widgetName);
        }
        else
        {
            setupLoadingPanel(widgetName, widgetContentColor, firstLoad);
        }
        
        //Nuova versione
        if(('<?= sanitizeJsonRelaxed2($_REQUEST['styleParameters']) ?>' !== "")&&('<?= sanitizeJsonRelaxed2($_REQUEST['styleParameters']) ?>' !== "null"))
        {
            styleParameters = JSON.parse('<?= sanitizeJsonRelaxed2($_REQUEST['styleParameters']) ?>');
        }
        
        if('<?= sanitizeJsonRelaxed2($_REQUEST['parameters']) ?>'.length > 0)
        {
            widgetParameters = JSON.parse('<?= sanitizeJsonRelaxed2($_REQUEST['parameters']) ?>');
        }
        
        if(widgetParameters !== null && widgetParameters !== undefined)
        {
            if(widgetParameters.hasOwnProperty("thresholdObject"))
            {
               thresholdObject = widgetParameters.thresholdObject; 
            }
        }
        
        sizeRows = parseInt("<?= escapeForJS($_REQUEST['size_rows']) ?>");
        sizeCols = parseInt("<?= escapeForJS($_REQUEST['size_columns']) ?>");
        
        loadData();
        
        $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>").on('customResizeEvent', function(event){
            resizeWidget();
            SnapChart.resize('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartContainer'); // patches-echarts: was .highcharts().reflow()
        });
        
        $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>").off('updateFrequency');
        $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>").on('updateFrequency', function(event){
                clearInterval(countdownRef);
                timeToReload = event.newTimeToReload;
                countdownRef = startCountdown(widgetName, timeToReload, <?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>, metricNameFromDriver, widgetTitleFromDriver, widgetHeaderColorFromDriver, widgetHeaderFontColorFromDriver, fromGisExternalContent, fromGisExternalContentServiceUri, fromGisExternalContentField, fromGisExternalContentRange, /*randomSingleGeoJsonIndex,*/ fromGisMarker, fromGisMapRef, fromGisFakeId);
        });
        
        countdownRef = startCountdown(widgetName, timeToReload, <?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>, metricNameFromDriver, widgetTitleFromDriver, widgetHeaderColorFromDriver, widgetHeaderFontColorFromDriver, fromGisExternalContent, fromGisExternalContentServiceUri, fromGisExternalContentField, fromGisExternalContentRange, /*randomSingleGeoJsonIndex,*/ fromGisMarker, fromGisMapRef, fromGisFakeId);

            },
            error: function(errorData)
            {
                
            }
        });

        openWs = function(widgetName)
        {
            try
            {
                <?php
                $genFileContent = parse_ini_file("../conf/environment.ini");
                $wsServerContent = parse_ini_file("../conf/webSocketServer.ini");
                $wsServerAddress = $wsServerContent["wsServerAddressWidgets"][$genFileContent['environment']['value']];
                $wsServerPort = $wsServerContent["wsServerPort"][$genFileContent['environment']['value']];
                $wsPath = $wsServerContent["wsServerPath"][$genFileContent['environment']['value']];
                $wsProtocol = $wsServerContent["wsServerProtocol"][$genFileContent['environment']['value']];
                $wsRetryActive = $wsServerContent["wsServerRetryActive"][$genFileContent['environment']['value']];
                $wsRetryTime = $wsServerContent["wsServerRetryTime"][$genFileContent['environment']['value']];
                echo 'wsRetryActive = "' . $wsRetryActive . '";';
                echo 'wsRetryTime = ' . $wsRetryTime . ';';
                echo 'webSocket = new WebSocket("' . $wsProtocol . '://' . $wsServerAddress . ':' . $wsServerPort . '/' . $wsPath . '");';
                ?>

            /*    webSocket.addEventListener('open', openWsConn);
                webSocket.addEventListener('close', wsClosed);

                setTimeout(function(){
                    webSocket.removeEventListener('close', wsClosed);
                    webSocket.removeEventListener('open', openWsConn);
                    webSocket.removeEventListener('message', manageIncomingWsMsg);
                    webSocket.close();
                    webSocket = null;
                }, (timeToReload - 2)*1000);    */

                webSocket=null;
                initWebsocket(widgetName, wsUrl, null, wsRetryTime*1000, function(socket){
                    //   console.log('socket initialized!');
                    //do something with socket...
                    webSocket = socket;
                    openWsConn();
                }, function(){
                    console.log('init of socket on failed!');
                });
            }
            catch(e)
            {
                wsClosed();
            }
        };

        manageIncomingWsMsg = function(msg)
        {
            var msgObj = JSON.parse(msg.data);

            switch(msgObj.msgType)
            {
                case "newNRMetricData":
                    if(encodeURIComponent(msgObj.metricName) === encodeURIComponent(metricName))
                    {
                        /*webSocket.close();
                        clearInterval(countdownRef);
                        <?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>(firstLoad, metricNameFromDriver, widgetTitleFromDriver, widgetHeaderColorFromDriver, widgetHeaderFontColorFromDriver, fromGisExternalContent, fromGisExternalContentServiceUri, fromGisExternalContentField, fromGisExternalContentRange, fromGisMarker, fromGisMapRef, fromGisFakeId);*/

                        //$('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartContainer').highcharts()

                        var newValue = msgObj.newValue;
                        // patches-echarts: removed unused "var point = $(...).highcharts().series[0].points[0];"
                        //    point.update(newValue);

                        if (newValue.metricId != null) {
                            rowParameters = JSON.stringify(newValue);
                        } else {
                            rowParameters = newValue;
                            sm_based = 'no';
                            if (udm != null) {
                                udm = null;
                            }
                        }
                        loadData();
                    }
                    break;

                default:
                    break;
            }
        };

        openWsConn = function(e)
        {
            var wsRegistration = {
                msgType: "ClientWidgetRegistration",
                userType: "widgetInstance",
                metricName: encodeURIComponent(metricName),
                widgetUniqueName: "<?= $_REQUEST['name_w'] ?>"
            };
            webSocket.send(JSON.stringify(wsRegistration));

            setTimeout(function(){
                webSocket.removeEventListener('close', wsClosed);
                webSocket.close();
            }, (timeToReload - 2)*1000);

            webSocket.addEventListener('message', manageIncomingWsMsg);
        };

        wsClosed = function(e)
        {
            if (webSocket != null) {
                webSocket.removeEventListener('close', wsClosed);
                webSocket.removeEventListener('open', openWsConn);
                webSocket.removeEventListener('message', manageIncomingWsMsg);
                webSocket = null;
                if (wsRetryActive === 'yes') {
                    setTimeout(openWs(widgetName), parseInt(wsRetryTime * 1000));
                }
            }
        };

        //Per ora non usata
        wsError = function(e)
        {
            if(wsRetryActive === 'yes')
            {
                setTimeout(openWs, parseInt(wsRetryTime*1000));
            }
        };

        function initWebsocket(widget, url, existingWebsocket, retryTimeMs, success, failed) {
            if (!existingWebsocket || existingWebsocket.readyState != existingWebsocket.OPEN) {
                if (existingWebsocket) {
                    existingWebsocket.close();
                }
                var websocket = new WebSocket(url);
                websocket.widget = widget;
                console.log("store websocket for "+widget)
            //    Window.webSockets[widget] = websocket;
                websocket.onopen = function () {
                    console.info('websocket opened! url: ' + url);
                    success(websocket);
                };
                websocket.onclose = function () {
                    console.info('websocket closed! url: ' + url + " reconnect in "+retryTimeMs+"ms");
                    //reconnect after a retryTime
                    setTimeout(function(){
                        initWebsocket(widget, url, existingWebsocket, retryTimeMs, success, failed);
                    }, retryTimeMs);
                };
                websocket.onerror = function (e) {
                    console.info('websocket error! url: ' + url);
                    console.info(e);
                };
            } else {
                success(existingWebsocket);
            }

            return;
        };

    });//Fine document ready
</script>

<div class="widget" id="<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_div">
    <div class='ui-widget-content'>
        <?php include '../widgets/widgetHeader.php'; ?>
        <?php include '../widgets/widgetCtxMenu.php'; ?>
        
        <div id="<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_loading" class="loadingDiv">
            <div class="loadingTextDiv">
                <p>Loading data, please wait</p>
            </div>
            <div class ="loadingIconDiv">
                <i class='fa fa-spinner fa-spin'></i>
            </div>
        </div>
        
        <div id="<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_content" class="content">
            <?php include '../widgets/commonModules/widgetDimControls.php'; ?>
            <div id="<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_noDataAlert" class="noDataAlert">
                <div id="<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_noDataAlertText" class="noDataAlertText">
                    No data available
                </div>
                <div id="<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_noDataAlertIcon" class="noDataAlertIcon">
                    <i class="fa fa-times"></i>
                </div>
            </div>
            <div id="<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartContainer" class="chartContainer"></div>
        </div>
    </div>	
</div> 

