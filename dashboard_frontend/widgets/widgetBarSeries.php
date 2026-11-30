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
require_once __DIR__.'/widgetDatabase.php';
$widgetDatabaseGuard = dashboardWidgetDatabaseBegin();
try {

   header("Cache-Control: private, max-age=$cacheControlMaxAge");
?>
<script src="../datetimepicker/build/js/bootstrap-datetimepicker.min.js"></script>
<script type='text/javascript'>
var <?= $_REQUEST['name_w'] ?>_loaded = false;
    $(document).ready(function <?= $_REQUEST['name_w'] ?>(firstLoad, metricNameFromDriver, widgetTitleFromDriver, widgetHeaderColorFromDriver, widgetHeaderFontColorFromDriver, fromGisExternalContent, fromGisExternalContentServiceUri, fromGisExternalContentField, fromGisExternalContentRange, /*randomSingleGeoJsonIndex,*/ fromGisMarker, fromGisMapRef)   
    {
        <?php
            $link = mysqli_connect($host, $username, $password);
            if (checkWidgetNameInDashboard($link, $_REQUEST['name_w'], $_REQUEST['id_dashboard']) === false) {
                eventLog("Returned the following ERROR in widgetBarSeries.php for the widget ".escapeForHTML($_REQUEST['name_w'])." is not instantiated or allowed in this dashboard.");
                exit();
            }

            $widgetCodeFromDb = null;
            $widgetNameSql = mysqli_real_escape_string($link, $_REQUEST['name_w']);
            $dashboardIdSql = mysqli_real_escape_string($link, $_REQUEST['id_dashboard']);
            $widgetCodeQuery = "SELECT code FROM Dashboard.Config_widget_dashboard WHERE name_w = '$widgetNameSql' AND id_dashboard = '$dashboardIdSql' LIMIT 1";
            $widgetCodeResult = mysqli_query($link, $widgetCodeQuery);
            if ($widgetCodeResult) {
                $widgetCodeRow = mysqli_fetch_assoc($widgetCodeResult);
                if ($widgetCodeRow && array_key_exists('code', $widgetCodeRow)) {
                    $widgetCodeFromDb = $widgetCodeRow['code'];
                }
            }
        ?>  
        var hostFile = "<?= escapeForJS($_REQUEST['hostFile']) ?>";
        var widgetCodeFromDb = <?= json_encode($widgetCodeFromDb, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        var widgetName = "<?= $_REQUEST['name_w'] ?>";
        var metricText = createMetricLabelTranslator(widgetName, <?= json_encode((int)($_REQUEST['id_dashboard'] ?? 0)) ?>);
     //   console.log("BarSeries: " + widgetName);
        var widgetContentColor = "<?= escapeForJS($_REQUEST['color_w']) ?>";
        var widgetHeaderColor = "<?= escapeForJS($_REQUEST['frame_color_w']) ?>";
        var widgetHeaderFontColor = "<?= escapeForJS($_REQUEST['headerFontColor']) ?>";
        var timeToReload = <?= sanitizeInt('frequency_w') ?>;
        var metricName = "<?= escapeForJS($_REQUEST['id_metric']) ?>";
        var elToEmpty = $("#<?= $_REQUEST['name_w'] ?>_table");
        var metricData, metricType, series, index, styleParameters, chartSeriesObject, fontSize, fontColor, legendWidth, xAxisCategories, chartType, highchartsChartType, chartColor, dataLabelsFontColor, 
            dataLabelsRotation, dataLabelsAlign, dataLabelsVerticalAlign, dataLabelsY, legendItemClickValue, stackingOption, dataLabelsFontSize, chartLabelsFontSize, 
            widgetHeight, metricName, aggregationGetData, getDataFinishCount, widgetTitle, countdownRef, chartRef, widgetParameters, infoJson, thresholdsJson, rowParameters, chartLabelsFontColor, appId, flowId, nrMetricType, groupByAttr, idMetric = null;
        var headerHeight = 25;      
        var embedWidget = <?= $_REQUEST['embedWidget']=='true'?'true':'false' ?>;
        var embedWidgetPolicy = '<?= escapeForJS($_REQUEST['embedWidgetPolicy']) ?>';
        var showTitle = "<?= escapeForJS($_REQUEST['showTitle']) ?>";
	    var hasTimer = "<?= escapeForJS($_REQUEST['hasTimer']) ?>";
	    var showHeader = null;
        var pattern = /Percentuale\//;
        var seriesDataArray = [];
        var serviceUri = "";
        var flipFlag = false;
        var webSocket, openWs, manageIncomingWsMsg, openWsConn, wsClosed = null;
        var deviceLabels = [];
        var metricLabels = [];
        var manualLabels = [];
        var sortSeriesStr, sortedSeries = null;
        var followPointerFlag = false;
        // --- patches-echarts (Phase 2): chart library. Widget choice = styleParameters.chartLibrary, else the platform default.
        var chartLibraryDefault = "<?= (isset($chartLibraryDefault) && $chartLibraryDefault === 'echarts') ? 'echarts' : 'highcharts' ?>";
        // --- end patches-echarts ---
        var code, connections, clickedVar, clickedCat, selectedDataJson = null;
        var <?= $_REQUEST['name_w'] ?>_clickExportState = false;

        /* BAR_SERIES_EXPORT_OPTIONS_START */
        function buildBarSeriesExportingOptions(currentStyleParameters, chartContainerSelector, jquery, onOpenStateChange)
        {
            return {
                enabled: currentStyleParameters !== null &&
                    currentStyleParameters !== undefined &&
                    currentStyleParameters.exportM === "enabled",
                buttons: {
                    contextButton: {
                        onclick: function(e) {
                            var container = jquery(chartContainerSelector);
                            if (container.hasClass("exportData")) {
                                container.removeClass("exportData");
                            } else {
                                container.addClass("exportData");
                            }
                            if (typeof onOpenStateChange === 'function') {
                                onOpenStateChange(container.hasClass("exportData"));
                            }
                            this.menuItemState = container.hasClass("exportData") ? 2 : 0;
                            if (e) {
                                e.stopPropagation();
                            }
                            if (!this.tooltip.isHidden) {
                                this.tooltip.hide(0);
                            }
                            var button = this.exportSVGElements[0];
                            this.contextMenu(
                                button.menuClassName,
                                this.options.exporting.buttons.contextButton.menuItems,
                                button.translateX,
                                button.translateY,
                                button.width,
                                button.height,
                                button
                            );
                            button.setState(2);
                        }
                    }
                }
            };
        }
        /* BAR_SERIES_EXPORT_OPTIONS_END */

        $(document).off('click.widgetBarSeriesExport_<?= $_REQUEST['name_w'] ?>');
        $(document).on('click.widgetBarSeriesExport_<?= $_REQUEST['name_w'] ?>', function() {
            if ((hostFile === "index" || hostFile === "config") && <?= $_REQUEST['name_w'] ?>_clickExportState) {
                var container = $("#<?= $_REQUEST['name_w'] ?>_chartContainer");
                container.removeClass("exportData");
                <?= $_REQUEST['name_w'] ?>_clickExportState = false;
            }
        });

        function getWidgetCode(fallbackCode)
        {
            if (widgetCodeFromDb !== null && widgetCodeFromDb !== "null" && widgetCodeFromDb !== "") {
                return widgetCodeFromDb;
            }

            return fallbackCode;
        }

        console.log("Entrato in widgetBarSeries --> " + widgetName);

        $(document).off('showBarSeriesFromExternalContent_' + widgetName);
        $(document).on('showBarSeriesFromExternalContent_' + widgetName, function(event)
        {

        if (event.event == 'set_time'){         
                               
                            if ((event.passedData == null)||(event.passedData.length === 0)){
                                var rows1=[];
                                $.ajax({
                                        url: "../controllers/getWidgetParams.php",
                                        type: "GET",
                                        data: {
                                            widgetName: "<?= $_REQUEST['name_w'] ?>"
                                        },
                                        async: true,
                                        dataType: 'json',
                                        success: function(widgetData) {
                                            rows1 = JSON.parse(widgetData.params.rowParameters);
                                            rowParameters = rows1;
                                            $('#<?= $_REQUEST['name_w'] ?>_datetimepicker').data("DateTimePicker").date(event.datetime); 
                                            var date = $('#<?= $_REQUEST['name_w'] ?>_datetimepicker').data("DateTimePicker").date();
                                            dateChoice = date;
                                            setupLoadingPanel(widgetName, widgetContentColor, firstLoad);
                                            populateWidget(true, date);  // U5: redraw now that the rows are back
                                            }
                                        });
                                            //////////////////////////////
                                            let newId = '';
                                            var events = [];
                                            var times = []; 
                                            //console.log(sessionStorage);
                                                    if(sessionStorage.getItem("events") == null){
                                                            newId = "BarSerieSelectTime";        
                                                            events.push("BarSerieSelectTime1");
                                                            times.push(typeof dateChoice !== 'undefined' ? dateChoice : event.datetime);
                                                            sessionStorage.setItem("events", JSON.stringify(events));
                                                            sessionStorage.setItem("times", JSON.stringify(times));
                                                            $('#BIMenuCnt').append('<div id="BarSerieSelectTime1" class="row" data-selected="false"></div>');
                                                            $('#BarSerieSelectTime1').append('<div class="col-md-12 orgMenuSubItemCnt">BarSerieSelectTime1</div>' );
                                                    }
                                                            events = JSON.parse(sessionStorage.getItem("events"));
                                                            times = (JSON.parse(sessionStorage.getItem("times")) || []);
                                                            console.log(events.length);
                                                            var count_events = events.length;
                                                                let j=1;
                                                                for(var e=0; e<count_events; e++){
                                                                if(events[e].includes("BarSerieSelectTime")){
                                                                    j++;
                                                                }
                                                                    
                                                                    newId = "BarSerieSelectTime"+j;
                                                                    if(!events.includes(newId)){
                                                                    events.push(newId);
                                                                    times.push(typeof dateChoice !== 'undefined' ? dateChoice : event.datetime);
                                                                    $('#BIMenuCnt').append('<div id="'+newId+'" class="row" data-selected="false"></div>');
                                                                    $('#'+newId).append('<div class="col-md-12 orgMenuSubItemCnt">'+newId+'</div>' );
                                                                    sessionStorage.setItem("times", JSON.stringify(times));
                                                                    sessionStorage.setItem("events", JSON.stringify(events));
                                                                    }
                                                                }
                                                            
                                                            
                                                            $('#'+newId).on( "click", function() {
                                                                var events = JSON.parse(sessionStorage.getItem("events"));
                                                                var times = (JSON.parse(sessionStorage.getItem("times")) || []);
                                                                if(newId.includes("BarSerieSelectTime")){
                                                                for(var e =0; e<events.length; e++){
                                                                if(events[e].includes("BarSerieSelectTime")){
                                                                var widgets = JSON.parse(sessionStorage.getItem("widgets"));
                                                                var index = JSON.parse(sessionStorage.getItem("events")).indexOf(newId);
                                                                var curr_data = times[index];
                                                                console.log(widgets);
                                                                        for(var w in widgets){
                                                                            if(widgets[w] != null){
                                                                                var new_currDate = new Date(curr_data);
                                                                                $('#'+widgets[w]+'_datetimepicker').data("DateTimePicker").date(new_currDate); 
                                                                                var date1 = $('#'+widgets[w]+'_datetimepicker').data("DateTimePicker").date();
                                                                                set_time(date1);
                                                                                //populateWidget(null, date1);
                                                                            }
                                                                        }
                                                                    }
                                                                  }
                                                                }
                                                            });
                                                $('.orgMenuSubItemCnt').mouseover(function() {
                                                $('.orgMenuSubItemCnt').css('cursor', 'pointer');
                                              });
                                            //////////////////////////////
                            }else{
                                $('#<?= $_REQUEST['name_w'] ?>_datetimepicker').data("DateTimePicker").date(event.datetime); 
                            }
                            timeNavCount = 0;
                            var oldElement = JSON.parse(sessionStorage.getItem("passedData"));
                            sessionStorage.setItem("passedData", JSON.stringify(oldElement))            
                        }
                    /////////

	    if(event.targetWidget === widgetName) {
            //console.log(event);
            if (sessionStorage.getItem("widgets") == null) {
                var widgets = [];
                widgets.push(widgetName);
                sessionStorage.setItem("widgets", JSON.stringify(widgets));
            } else {
                var widgets = JSON.parse(sessionStorage.getItem("widgets"));
                if (!widgets.includes(widgetName)) {
                    widgets.push(widgetName);
                    sessionStorage.setItem("widgets", JSON.stringify(widgets));
                }
            }

            if (sessionStorage.getItem("passedData") == null || sessionStorage.getItem("passedData") == "[object Object]") {
                var init = [];
                var firstEl = {};
                firstEl.passedData = event.passedData;
                firstEl.name = widgetName;
                if (sessionStorage.getItem("events") == null) {
                    firstEl.eventIndex = 0;
                } else {
                    firstEl.eventIndex = JSON.parse(sessionStorage.getItem("events")).length - 1;
                }
                init.push(firstEl);
                sessionStorage.setItem("passedData", JSON.stringify(init));
            } else {
                var newEl = {};
                newEl.passedData = event.passedData;
                newEl.name = widgetName;
                if (sessionStorage.getItem("events") == null) {
                    newEl.eventIndex = 0;
                } else {
                    newEl.eventIndex = JSON.parse(sessionStorage.getItem("events")).length - 1;
                }
                var oldElement = JSON.parse(sessionStorage.getItem("passedData"));
                if (oldElement) {
                    oldElement.push(newEl);
                    sessionStorage.setItem("passedData", JSON.stringify(oldElement));
                }
                //console.log(sessionStorage);
            }
            var newValue = event.passedData;
            rowParameters = newValue;
            setupLoadingPanel(widgetName, widgetContentColor, firstLoad);
            populateWidget(true);
        }
            
        });
	$(document).off('reloadPreviousContent_' + widgetName);
        $(document).on('reloadPreviousContent_' + widgetName, function(event){
            var passedData = JSON.parse(sessionStorage.getItem("passedData"));
                    if (passedData === null) {
                    console.log("The value is null");
                    if(t == -1){
                            $('body').trigger({
                                type: "resetContent_"+widgetName
                            });
                        }
                        else{
                            //rowParameters = passedData[t].passedData;
                            console.log(rowParameters);                          
                            populateWidget(false,rowParameters);
                        }
                    } else {
                    // Handle the case when the value is defined and valid
                    console.log("The value is:"+ passedData);
                    //
                        var j = 0;
                        var t = -1;
                        while(passedData[j].eventIndex <= event.index && j < passedData.length - 1){
                            if(passedData[j].name === widgetName){
                                t = j;
                            }
                            j = j+1;
                        }
                        $("#" + widgetName + "_loading").css("display", "block");
                        if(t == -1){
                            $('body').trigger({
                                type: "resetContent_"+widgetName
                            });
                        }else{
                            rowParameters = passedData[t].passedData;
                            populateWidget();
                        }

                }
        });
		
        var seriesCalendar = $('#<?= $_REQUEST['name_w'] ?>_datetimepicker');
        seriesCalendar.datetimepicker({
            showTodayButton: true,
            useCurrent: false,
            widgetPositioning:{
                horizontal: 'auto',
                vertical: 'auto',
				autoSize: true
				//container: '#<?= $_REQUEST['name_w'] ?>_datetimepicker_cotainer',
				//container: '#<?= $_REQUEST['name_w'] ?>_div'
            }
        });

        //Definizioni di funzione specifiche del widget

        function serializeAndDisplay(rowParameters, seriesDataArray, editLabels, groupByAttr, fromCode) {

            deviceLabels = [];
            metricLabels = [];
            var auxLabels = [];
            let mappedSeriesDataArray = [];

            metricLabels = getMetricLabelsForBarSeries(rowParameters);
            deviceLabels = getDeviceLabelsForBarSeries(rowParameters);
            if (groupByAttr != null) {
                //if (groupByAttr == "metrics") {
                if (groupByAttr == "value type") {
                    flipFlag = false;
            //    } else if (groupByAttr == "device") {
                } else if (groupByAttr == "value name") {
                    flipFlag = true;
                }
            } else {
                flipFlag = false;
            }
            if (flipFlag !== true) {
                mappedSeriesDataArray = buildBarSeriesArrayMap(seriesDataArray);
            } else {
                mappedSeriesDataArray = buildBarSeriesArrayMap2(seriesDataArray);
                auxLabels = metricLabels;
                metricLabels = deviceLabels;
                deviceLabels = auxLabels;
            }

            series = serializeSensorDataForBarSeries(mappedSeriesDataArray, metricLabels, deviceLabels, flipFlag);
            if (editLabels != null && flipFlag === true && !fromCode) {
                if (deviceLabels[0] != editLabels[0]) {
                    metricLabels = editLabels;
                }
            }

            xAxisCategories = metricLabels.slice();

            widgetHeight = parseInt($("#<?= $_REQUEST['name_w'] ?>_chartContainer").height() + 25);

            chartSeriesObject = getChartSeriesObject(series, editLabels, fromCode);
            legendWidth = $("#<?= $_REQUEST['name_w'] ?>_content").width();
            //    xAxisCategories = getXAxisCategories(series, widgetHeight);

            if(firstLoad !== false)
            {
                showWidgetContent(widgetName);
                $('#<?= $_REQUEST['name_w'] ?>_noDataAlert').hide();
                $("#<?= $_REQUEST['name_w'] ?>_chartContainer").show();
                $("#<?= $_REQUEST['name_w'] ?>_table").show();
            }
            else
            {
                elToEmpty.empty();
                $('#<?= $_REQUEST['name_w'] ?>_noDataAlert').hide();
                $("#<?= $_REQUEST['name_w'] ?>_chartContainer").show();
                $("#<?= $_REQUEST['name_w'] ?>_table").show();
            }

            if (!fromCode) {
                $.ajax({
                    url: "../widgets/updateBarSeriesParameters.php",
                    type: "GET",
                    data: {
                        widgetName: "<?= $_REQUEST['name_w'] ?>",
                        series: series
                    },
                    async: true,
                    dataType: 'json',
                    success: function (widgetData) {

                    },
                    error: function (errorData) {
                        metricData = null;
                     //   console.log("Error in updating widgetBarSeries: <?= $_REQUEST['name_w'] ?>");
                     //   console.log(JSON.stringify(errorData));
                    }
                });
            }
            drawDiagram();

        }

        function showModalFieldsInfoFirstAxis()
        {
            var label = $(this).attr("data-label");
            var id = label.replace(/\s/g, '_');
            var info = infoJson.firstAxis[id];
            
            $('#modalWidgetFieldsInfoTitle').html("Detailed info for field <b>" + label + "</b>");
            $('#modalWidgetFieldsInfoContent').html(info);


            $('#modalWidgetFieldsInfo').css({
                'vertical-align': 'middle',
                'position': 'absolute',
                'top': '10%'
            });
            $('#modalWidgetFieldsInfo').modal('show');
        }

       
        function showModalFieldsInfoSecondAxis()
        {
            var label = $(this).attr("data-label");
            var id = label.replace(/\s/g, '_');
            var info = infoJson.secondAxis[id];

            $('#modalWidgetFieldsInfoTitle').html("Detailed info for field <b>" + label + "</b>");
            $('#modalWidgetFieldsInfoContent').html(info);

            $('#modalWidgetFieldsInfo').css({
                'vertical-align': 'middle',
                'position': 'absolute',
                'top': '10%'
            });
            $('#modalWidgetFieldsInfo').modal('show');
        }
        
        
        function seriesDisplayName(series, plainText) {
            var eligible = Boolean(series.options && series.options.s4cMetricSeries);
            return plainText === true
                ? metricText.label(rowParameters, series.name, eligible)
                : metricText.htmlLabel(rowParameters, series.name, eligible);
        }

        function labelsFormat(plainText)
        {
            var format, test = null;
        
            switch(styleParameters.dataLabels)
            {
                case "no":
                    format = "";
                    break;
                    
                case "value":
                    format = this.y;
                    break;
                    
                case "full":
                    format = seriesDisplayName(this.series, plainText) + ': ' + this.y;
                    break;
                    
                default:
                    format = this.y;
                    break;    
            }
            return format;
        }
        
        function getChartSeriesObject(series, xAxisLabelsEdit, fromCode)
        {
            var chartSeriesObject, singleObject, seriesName, seriesValue, seriesValues, zonesObject, zonesArray, inf, sup, i = null;
            
            if(series !== null)
            {
                chartSeriesObject = [];
                
                var seriesArray = null;
                    
                    for (var i in series.secondAxis.series) 
                    {
                        if (xAxisLabelsEdit != null) {
                        //    if (xAxisLabelsEdit.length == series.secondAxis.labels.length) {
                            if (!flipFlag) {
                                if (xAxisLabelsEdit.length == series.secondAxis.labels.length && !fromCode) {
                                    if (rowParameters[0].metricHighLevelType != "Dynamic") {
                                        seriesName = xAxisLabelsEdit[i];
                                    } else {
                                        seriesName = series.secondAxis.labels[i];
                                    }
                                } else {
                                    seriesName = series.secondAxis.labels[i];
                                }
                            } else {
                                // flipped case
                                seriesName = series.secondAxis.labels[i];
                            }
                        } else {
                            seriesName = series.secondAxis.labels[i];
                        }
                    /*    if (series.secondAxis.series[i] == "") {
                            seriesValues = 0;
                        } else {*/
                            seriesValues = series.secondAxis.series[i];
                    //    }

                        //if(styleParameters.barsColorsSelect === 'manual')
                        if((styleParameters.barsColorsSelect === 'manual')&&((metricNameFromDriver === "undefined")||(metricNameFromDriver === undefined)||(metricNameFromDriver === "null")||(metricNameFromDriver === null)))
                        {
                            singleObject = {
                                name: seriesName,
                                s4cMetricSeries: flipFlag === true && seriesName === series.secondAxis.labels[i],
                                data: seriesValues,
                                color: styleParameters.barsColors[i],
                                dataLabels: {
                                    useHTML: false,
                                    enabled: true,
                                    inside: true,
                                    rotation: dataLabelsRotation,
                                    overflow: 'justify',
                                    crop: true,
                                    align: dataLabelsAlign,
                                    verticalAlign: dataLabelsVerticalAlign,
                                    y: dataLabelsY,
                                    formatter: labelsFormat,
                                    style: {
                                        fontFamily: 'Montserrat',
                                        fontSize: styleParameters.dataLabelsFontSize + "px",
                                        color: styleParameters.dataLabelsFontColor,
                                        fontWeight: 'bold',
                                        fontStyle: 'italic',
                                        "text-shadow": "1px 1px 1px rgba(0,0,0,0.10)"
                                    }
                                }
                            };
                        }
                        else
                        {
                            singleObject = {
                                name: seriesName,
                                s4cMetricSeries: flipFlag === true && seriesName === series.secondAxis.labels[i],
                                data: seriesValues,
                                dataLabels: {
                                    useHTML: false,
                                    enabled: true,
                                    inside: true,
                                    rotation: dataLabelsRotation,
                                    overflow: 'justify',
                                    crop: true,
                                    align: dataLabelsAlign,
                                    verticalAlign: dataLabelsVerticalAlign,
                                    y: dataLabelsY,
                                    formatter: labelsFormat,
                                    style: {
                                        fontFamily: 'Montserrat',
                                        fontSize: styleParameters.dataLabelsFontSize + "px",
                                        color: styleParameters.dataLabelsFontColor,
                                        fontWeight: 'bold',
                                        fontStyle: 'italic',
                                        "text-shadow": "1px 1px 1px rgba(0,0,0,0.10)"
                                    }
                                }
                            };
                        }
                        chartSeriesObject.push(singleObject);
                    }
            }
            return chartSeriesObject;
        }
        
        // --- patches-echarts (Phase 2): Highcharts or ECharts, chosen per widget ---
        // Point click, shared by both libraries (was plotOptions.series.point.events.click).
        function onBarPointClick(category, seriesName) {
				    let newId;	
            if (styleParameters.enableCKEditor && styleParameters.enableCKEditor == "ckeditor" && code) {
                selectedData = {};
                selectedData.event = "click";
                var dataString = "";
                if (groupByAttr == "value name") {
                    clickedVar = category;
                    clickedCat = seriesName;
                } else {
                    clickedVar = seriesName;
                    clickedCat = category;
                }
                for (var n = 0; n < seriesDataArray.length; n++) {
                    if (seriesDataArray[n].metricType == clickedCat && seriesDataArray[n].metricName == clickedVar) {
                        selectedData.value = seriesDataArray[n];
                        if (connections != null) {
                            selectedData.connections = connections;
                        }
                        selectedDataJson = JSON.stringify(selectedData);
                        try {
						                            if(selectedData.value.metricName != "")
                            	execute_<?= $_REQUEST['name_w'] ?>(selectedDataJson);
                        } catch(e) {
                            console.log("Error in JS function from bar click on " + widgetName);
                        }
                    }
                }

                let j=1;
                if(sessionStorage.getItem("events") == null){

                    newId = "BarClick1";
                    var events = [];
                    events.push("BarClick1");
                    sessionStorage.setItem("events", JSON.stringify(events));
                }
                else{
                    var events = JSON.parse(sessionStorage.getItem("events"));
                    for(var e in events){
                        if(events[e].slice(0,8) == "BarClick")
                            j = j+1;
                    }
                    newId = "BarClick"+j;
                    events.push("BarClick" + j);
                    sessionStorage.setItem("events", JSON.stringify(events));
                    //console.log(selectedDataJson);
                }

            }

            $('#BIMenuCnt').append('<div id="'+newId+'" class="row" data-selected="false"></div>');
            $('#'+newId).append('<div class="col-md-12 orgMenuSubItemCnt">'+newId+'</div>' );
            $('#'+newId).on( "click", function() {
                var widgets = JSON.parse(sessionStorage.getItem("widgets"));
                var index = JSON.parse(sessionStorage.getItem("events")).indexOf(newId);
                for(var w in widgets){
                    if(widgets[w] != null){
                        $('body').trigger({
                            type: "reloadPreviousContent_"+widgets[w],
                            index: index
                        });
                    }
                }
            });
            $( '#'+newId ).mouseover(function() {
                $('#'+newId).css('cursor', 'pointer');
            });

        }

        function barChartLibrary() {
            return SnapChart.resolveLibrary(styleParameters ? styleParameters.chartLibrary : null, chartLibraryDefault, true);
        }

        function barStripHtml(s) {
            return String(s === null || s === undefined ? '' : s).replace(/<[^>]*>/g, '');
        }

        // Context like Highcharts' "this" in a point formatter, so the widget's own formatters run unchanged.
        function barPointContext(p, sourceSeries) {
            var category = xAxisCategories ? xAxisCategories[p.dataIndex] : p.name;
            var seriesName = (p.data && p.data.snapSeriesName !== undefined) ? p.data.snapSeriesName : p.seriesName;
            return {y: p.value, x: category, category: category, key: category, color: p.color,
                    series: {name: seriesName, options: sourceSeries && sourceSeries.get(seriesName)},
                    point: {y: p.value, category: category, color: p.color}};
        }

        function barCategoryDisplayName(category) {
            var fallback = barStripHtml(getMetricDisplayLabel(rowParameters, category));
            return metricText.label(rowParameters, category, flipFlag !== true, false, fallback);
        }

        // Threshold lines (same data as onDraw): one dashed segment per range max, across each category band.
        function barThresholdMarkLine(horizontal) {
            if (!((thresholdsJson !== null) && (thresholdsJson !== undefined) && (thresholdsJson !== 'undefined') &&
                  thresholdsJson.thresholdObject && (groupByAttr == thresholdsJson.thresholdObject.target))) {
                return null;
            }
            var fields = thresholdsJson.thresholdObject.firstAxis ? thresholdsJson.thresholdObject.firstAxis.fields : [];
            var data = [];
            for (var i = 0; i < (fields || []).length; i++) {
                var thr = fields[i].thrSeries || [];
                for (var j = 0; j < thr.length; j++) {
                    var v = parseFloat(thr[j].max);
                    if (isNaN(v)) {
                        continue;
                    }
                    var a = horizontal ? {coord: [v, i - 0.4]} : {coord: [i - 0.4, v]};
                    var b = horizontal ? {coord: [v, i + 0.4]} : {coord: [i + 0.4, v]};
                    var color = thr[j].color || '#ff0000';
                    a.lineStyle = {color: color, type: [6, 3], width: 1};
                    a.label = {show: true, formatter: String(thr[j].desc !== '' && thr[j].desc !== undefined ? thr[j].desc : thr[j].max),
                               position: 'end', color: '#000000', backgroundColor: color, padding: [1, 3],
                               fontFamily: 'Montserrat', fontSize: 10, fontWeight: 'bold', fontStyle: 'italic'};
                    data.push([a, b]);
                }
            }
            return data.length ? {silent: true, symbol: 'none', data: data} : null;
        }

        // ECharts options built from the same data as Highcharts (chartSeriesObject, xAxisCategories, styleParameters).
        var barEcLegendSelected = {};  // legend state kept across rebuilds (sorting needs a rebuild on legend click)

        function barSortedSeries(orig, order) {
            var visible = orig.filter(function (s) { return barEcLegendSelected[s.name] !== false; });
            var nCat = 0;
            visible.forEach(function (s) { nCat = Math.max(nCat, s.data.length); });
            var ranks = visible.map(function (s, k) {
                return {type: 'bar', name: '__snapRank' + k, data: [], barGap: s.barGap, barCategoryGap: s.barCategoryGap,
                        label: s.label, legendHoverLink: false};
            });
            for (var c = 0; c < nCat; c++) {
                var vals = visible.map(function (s, idx) {
                    var v = s.data[c];
                    return {v: v, n: (typeof v === 'number' && !isNaN(v)) ? v : 0, name: s.name, color: s.itemStyle.color, idx: idx};
                });
                vals.sort(function (a, b) {
                    var d = (order === 'ascendent') ? a.n - b.n : b.n - a.n;
                    return d !== 0 ? d : a.idx - b.idx;
                });
                vals.forEach(function (x, k) {
                    ranks[k].data.push({value: x.v, itemStyle: {color: x.color, borderColor: '#ffffff', borderWidth: 1}, snapSeriesName: x.name});  // F45
                });
            }
            var legendOnly = orig.map(function (s) {
                return {type: 'line', name: s.name, data: [], itemStyle: {color: s.itemStyle.color}, lineStyle: {color: s.itemStyle.color}};
            });
            return legendOnly.concat(ranks);
        }

        function buildEChartsOptions() {
            var horizontal = (highchartsChartType === 'bar');  // Highcharts 'bar' = horizontal bars, 'column' = vertical
            var option = SnapChart.echartsBaseOptions({fontFamily: 'Montserrat'});
            var yAxisText = (seriesDataArray.length > 0) ? seriesDataArray[0].metricValueUnit : null;
            var categoryAxis = {
                type: 'category',
                data: (xAxisCategories || []).slice(),
                axisTick: {show: false}, axisLine: {lineStyle: {color: '#ccd6eb'}},  // F45
                axisLabel: {
                    fontFamily: 'Montserrat', fontWeight: 'bold',
                    fontSize: parseFloat(styleParameters.rowsLabelsFontSize) || 12,
                    color: styleParameters.rowsLabelsFontColor || '#666666',
                    formatter: barCategoryDisplayName
                }
            };
            var valueAxis = {
                type: 'value',
                snapHc: {threshold: 0, horiz: horizontal, labelFontSize: parseFloat(styleParameters.colsLabelsFontSize) || 11},  // F3: scale like Highcharts
                name: yAxisText || '',
                nameLocation: 'middle',
                nameGap: horizontal ? 25 : 40,
                splitLine: {lineStyle: {color: '#e6e6e6'}},
                axisLabel: {
                    fontFamily: 'Montserrat', fontWeight: 'bold',
                    fontSize: parseFloat(styleParameters.colsLabelsFontSize) || 12,
                    color: styleParameters.colsLabelsFontColor || '#666666'
                }
            };
            if (horizontal) {
                categoryAxis.inverse = true;  // Highcharts draws the first category at the top
            }
            (horizontal ? valueAxis : categoryAxis).axisLabel.margin = 10;  // F45
            if (horizontal) { valueAxis.nameGap = 27; }
            option.xAxis = horizontal ? valueAxis : categoryAxis;
            option.yAxis = horizontal ? categoryAxis : valueAxis;
            if (!horizontal) {
                valueAxis.nameRotate = 90;  // like the Highcharts y-axis title
            }
            // containLabel does not reserve room for the axis name: add it to the grid margin
            option.grid = {left: (!horizontal && yAxisText) ? 30 : 10, right: 20, top: 20, bottom: (horizontal && yAxisText) ? 60 : 40, containLabel: true,
                           snapHcPlot: horizontal ? {xTitleGap: 19} : true};  // F13: plot height like Highcharts (inverted: y-axis title at the bottom)

            var showLabels = styleParameters.dataLabels !== 'no';
            var rotate = -(parseFloat(dataLabelsRotation) || 0);  // Highcharts rotates clockwise, ECharts counter-clockwise
            var series = [];
            var sourceSeries = new Map();
            for (var i = 0; i < (chartSeriesObject || []).length; i++) {
                var s = chartSeriesObject[i];
                sourceSeries.set(s.name, s);
                var item = {
                    type: 'bar',
                    name: s.name,
                    data: (s.data || []).map(function (v) {
                        return (v === null || v === undefined || v === '') ? null : Number(v);
                    }),
                    barGap: '0%',
                    barCategoryGap: '20%',
                    labelLayout: {hideOverlap: true},  // F16: overlapping labels hidden, like Highcharts
                    label: {
                        show: showLabels,
                        position: 'inside',
                        rotate: rotate,
                        fontFamily: 'Montserrat', fontWeight: 'bold', fontStyle: 'italic',
                        fontSize: parseFloat(styleParameters.dataLabelsFontSize) || 11,
                        color: styleParameters.dataLabelsFontColor || '#000000',
                        formatter: function (p) {
                            var out = labelsFormat.call(barPointContext(p, sourceSeries), true);
                            return (out === null || out === undefined) ? '' : String(out);
                        }
                    }
                };
                item.itemStyle = {color: s.color || option.color[i % option.color.length], borderColor: '#ffffff', borderWidth: 1};  // F45
                if (stackingOption) {
                    item.stack = 'total';
                }
                series.push(item);
            }
            var legendNames = series.map(function (it) { return it.name; });
            var sortOrder = (sortSeriesStr === 'ascendent' || sortSeriesStr === 'descendent') ? sortSeriesStr : null;
            if (stackingOption) {
                // Highcharts stacks with reversedStacks: the first series is drawn farthest from the axis
                series.reverse();
            } else if (sortOrder && series.length > 1) {
                series = barSortedSeries(series, sortOrder);
            }
            var thr = barThresholdMarkLine(horizontal);
            if (thr && series.length) {
                series[series.length - 1].markLine = thr;
            }
            option.series = series;

            option.tooltip.trigger = 'item';
            option.tooltip.snapHcTip = {gradient: true};  // F41
            if (sortSeriesStr != null && sortSeriesStr != "no") {
                option.tooltip.snapHcTip.follow = true;
                option.tooltip.snapHcTip.positioner = function (labelWidth, labelHeight, point) {
                    if (styleParameters.chartType != "horizontal") {
                        return {x: point.plotX - labelWidth / 3, y: point.plotY - labelHeight};
                    }
                    return {x: point.plotX, y: point.plotY + (sortSeriesStr != "ascendent" ? labelHeight / 2 : -labelHeight / 2)};
                };
            }
            option.tooltip.formatter = function (p) {
                var ctx = barPointContext(p, sourceSeries);
                var header = '<span style="font-size: 10px">' + escapeWidgetTranslationHTML(barCategoryDisplayName(ctx.category)) + '</span><br/>';
                return header + drawDiagramPointFormatter.call(ctx);
            };

            option.legend = {
                itemStyle: {borderWidth: 0},  // F45: no bar border on the icons
                data: legendNames,
                selected: barEcLegendSelected,
                show: true, bottom: 0, type: 'plain', snapWrap: true, icon: 'circle', itemWidth: parseFloat(styleParameters.legendFontSize) || 12, itemHeight: parseFloat(styleParameters.legendFontSize) || 12, itemGap: 24,  // F4
                textStyle: {fontFamily: 'Montserrat', fontSize: parseFloat(styleParameters.legendFontSize) || 12,
                            color: styleParameters.legendFontColor || '#333333'},
                formatter: function (name) {
                    var label = checkManualLabels(rowParameters) && styleParameters.groupByAttr === "value name"
                        ? findBarSingleLabel(rowParameters, name, styleParameters.groupByAttr) : name;
                    return label === name
                        ? seriesDisplayName({name: name, options: sourceSeries.get(name)}, true)
                        : getMetricDisplayLabel(rowParameters, label);
                }
            };

            (function (lg) {  // F14: legend like Highcharts (itemDistance 24, rows = line height, bold, text-shadow)
                var fs = lg.textStyle.fontSize;
                lg.bottom = 13;
                lg.itemGap = 0;
                lg.textStyle.padding = [0, 24, 0, 0];
                lg.textStyle.lineHeight = fs < 24 ? fs + 3 : Math.round(fs * 1.2);
                lg.textStyle.fontWeight = 'bold';
                lg.textStyle.textShadowColor = 'rgba(0,0,0,0.25)';
                lg.textStyle.textShadowBlur = 1;
                lg.textStyle.textShadowOffsetX = 1;
                lg.textStyle.textShadowOffsetY = 1;
            })(option.legend);
            if (styleParameters && styleParameters.exportM === "enabled") {
                option.toolbox = {show: false, feature: {}, snapHcExport: true};  // F34: export menu like Highcharts
            }
            return option;
        }

        // Legend click for CSBL code, the same selectedData as the Highcharts legendItemClick handler.
        function onBarLegendSelectChanged(params, chart) {
            if (!(styleParameters.enableCKEditor && styleParameters.enableCKEditor == "ckeditor" && code)) {
                return;
            }
            var selectedData = {event: "legendItemClick", layers: [], metrics: []};
            var opt = chart.getOption();
            var cats = (opt.xAxis[0].type === 'category' ? opt.xAxis[0].data : opt.yAxis[0].data) || [];
            for (var m = 0; m < cats.length; m++) {
                selectedData.metrics[m] = cats[m];
            }
            var it = 0;
            for (var name in params.selected) {
                selectedData.layers[it++] = {name: name, visible: !!params.selected[name]};
            }
            let j = 1;
            var events;
            if (sessionStorage.getItem("events") == null) {
                events = ["BarLegendClick1"];
                sessionStorage.setItem("events", JSON.stringify(events));
            } else {
                events = JSON.parse(sessionStorage.getItem("events"));
                for (var e in events) {
                    if (events[e].slice(0, 14) == "BarLegendClick") j = j + 1;
                }
                events.push("BarLegendClick" + j);
                sessionStorage.setItem("events", JSON.stringify(events));
            }
            let newId = "BarLegendClick" + j;
            $('#BIMenuCnt').append('<div id="' + newId + '" class="row" data-selected="false"></div>');
            $('#' + newId).append('<div class="col-md-12 orgMenuSubItemCnt">' + newId + '</div>');
            $('#' + newId).on("click", function () {
                var widgets = JSON.parse(sessionStorage.getItem("widgets"));
                var index = JSON.parse(sessionStorage.getItem("events")).indexOf(newId);
                for (var w in widgets) {
                    if (widgets[w] != null) {
                        $('body').trigger({type: "reloadPreviousContent_" + widgets[w], index: index});
                    }
                }
            });
            $('#' + newId).mouseover(function () { $('#' + newId).css('cursor', 'pointer'); });
            if (connections != null) {
                selectedData.connections = connections;
            }
            selectedDataJson = JSON.stringify(selectedData);
            try {
                execute_<?= $_REQUEST['name_w'] ?>(selectedDataJson);
            } catch (e) {
                console.log("Error in JS function from legend bar click on " + widgetName);
            }
        }

        function drawDiagram()
        {
            var lib = barChartLibrary();
            var containerSel = '#<?= $_REQUEST['name_w'] ?>_chartContainer';
            if (lib === 'echarts') {
                chartRef = null;
                barEcLegendSelected = {};
                var handle = SnapChart.create('echarts', containerSel, buildEChartsOptions());
                if (handle) {
                    metricText.refreshECharts(handle, rowParameters);
                    handle.chart.on('click', function (params) {
                        if (params.componentType === 'series') {
                            onBarPointClick(barPointContext(params).category, barPointContext(params).series.name);
                        }
                    });
                    handle.chart.on('legendselectchanged', function (params) {
                        barEcLegendSelected = $.extend({}, params.selected);
                        if (!stackingOption && (sortSeriesStr === 'ascendent' || sortSeriesStr === 'descendent')) {
                            handle.chart.setOption(buildEChartsOptions(), true);
                            if (SnapChart.fitLegend) { SnapChart.fitLegend(handle.chart); }
                        }
                        onBarLegendSelectChanged(params, handle.chart);
                    });
                }
            } else if (lib === 'highcharts') {
                if (window.echarts && echarts.getInstanceByDom($(containerSel)[0])) {
                    SnapChart.dispose(containerSel);
                }
                drawDiagramHighcharts();
            } else {
                SnapChart.showNotAvailable(containerSel);
            }
        }
        // --- end patches-echarts ---

        // patches-echarts: tooltip point formatter shared by Highcharts and ECharts (unchanged code)
        var drawDiagramPointFormatter = function()
                    {
                        var field = this.series.name;
                        var thresholdObject, desc, min, max, color, label, index, message = null;
                        var rangeOnThisField = false;
                        var dataStringInPopup = "";
                        var dateMessage = "";

                        for (var n = 0; n < seriesDataArray.length; n++) {
                            if (flipFlag) {
                                if (seriesDataArray[n].metricType == field) {
                                    dataStringInPopup = seriesDataArray[n].measuredTime;
                                } else if (styleParameters.editDeviceLabels) {
                                    if (seriesDataArray[n].metricType == series.secondAxis.labels[styleParameters.editDeviceLabels.indexOf(field)]) {
                                        dataStringInPopup = seriesDataArray[n].measuredTime;
                                    }
                                }
                            } else {
                                if (seriesDataArray[n].metricName == field) {
                                    dataStringInPopup = seriesDataArray[n].measuredTime;
                                } else if (styleParameters.editDeviceLabels) {
                                    if (seriesDataArray[n].metricName == series.secondAxis.labels[styleParameters.editDeviceLabels.indexOf(field)]) {
                                        dataStringInPopup = seriesDataArray[n].measuredTime;
                                    }
                                }
                            }
                        }

                        if((thresholdsJson !== null)&&(thresholdsJson !== undefined)&&(thresholdsJson !== 'undefined')&&(groupByAttr == thresholdsJson.thresholdObject.target)&&((metricNameFromDriver === "undefined")||(metricNameFromDriver === undefined)||(metricNameFromDriver === "null")||(metricNameFromDriver === null)))
                        {
                            thresholdObject = thresholdsJson.thresholdObject.firstAxis.fields;

                            if(thresholdsJson.thresholdObject.firstAxis.fields.length > 0)
                            {
                                if(this.category.indexOf('thrLegend') > 0)
                                {
                                    label = this.category.substring(this.category.indexOf('<span class="inline">'));
                                    label = label.replace('<span class="inline">', '');
                                    label = label.replace('</span>', ''); 
                                    label = label.replace('<b class="caret">', '');
                                    label = label.replace('</b></a>', '');
                                    label = label.replace('<ul class="dropdown-menu thrLegend">', '');//Lascialo così
                                    label = label.replace('<ul class="dropdown-menu">', '');
                                    label = label.replace('</ul></div>', '');
                                }
                                else
                                {
                                    if(this.category.indexOf('<span>') > 0)
                                    {
                                        label = this.category.substring(this.category.indexOf('<span>'));
                                        label = label.replace("<span>", "");
                                        label = label.replace("</span>", "");
                                    }
                                    else
                                    {
                                        label = this.category;
                                    }
                                }

                                for(var i in thresholdsJson.thresholdObject.firstAxis.fields)
                                {
                                    if(label === thresholdsJson.thresholdObject.firstAxis.fields[i].fieldName)
                                    {
                                        if(thresholdsJson.thresholdObject.firstAxis.fields[i].thrSeries.length > 0) 
                                        {
                                            for(var j in thresholdsJson.thresholdObject.firstAxis.fields[i].thrSeries)
                                            {
                                                if((parseFloat(this.y) >= thresholdsJson.thresholdObject.firstAxis.fields[i].thrSeries[j].min)&&(parseFloat(this.y) < thresholdsJson.thresholdObject.firstAxis.fields[i].thrSeries[j].max))
                                                {
                                                    desc = thresholdsJson.thresholdObject.firstAxis.fields[i].thrSeries[j].desc;
                                                    min = thresholdsJson.thresholdObject.firstAxis.fields[i].thrSeries[j].min;
                                                    max = thresholdsJson.thresholdObject.firstAxis.fields[i].thrSeries[j].max;
                                                    color = thresholdsJson.thresholdObject.firstAxis.fields[i].thrSeries[j].color;
                                                    rangeOnThisField = true;
                                                }
                                                else
                                                {
                                                    message = "This value doesn't belong to any of the defined ranges";
                                                    dateMessage = "Date: " + dataStringInPopup;
                                                }
                                            }
                                        }
                                        else
                                        {
                                            rangeOnThisField = false;
                                            message = "No range defined on this field";
                                            dateMessage = "Date: " + dataStringInPopup;
                                        }
                                    } else {
                                        dateMessage = "Date: " + dataStringInPopup;
                                    }
                                }
                            }
                            else
                            {
                                rangeOnThisField = false;
                                message = "No range defined on this field";
                                dateMessage = "Date: " + dataStringInPopup;
                            }
                        }
                        else
                        {
                            rangeOnThisField = false;
                            message = "No range defined on this field";
                            dateMessage = "Date: " + dataStringInPopup;
                        }


                        if(rangeOnThisField)
                        {
                            if((desc !== null)&&(desc !== ''))
                            {
                                return '<span style="color:' + this.color + '">\u25CF</span><b> ' + seriesDisplayName(this.series) + '</b>: <b>' + this.y + '</b><br/>' +
                                       '<span style="color:' + this.color + '">\u25CF</span> ' + 'Range: between <b>' + min + '</b> and <b>' + max + '</b><br/>' +
                                       '<span style="color:' + this.color + '">\u25CF</span> ' + 'Classification: <b>' + desc + '</b>' +
                                        '<span style="color:' + this.color + '">\u25CF</span> ' + dateMessage + '<br/>';
                            }
                            else
                            {
                                return '<span style="color:' + this.color + '">\u25CF</span><b> ' + seriesDisplayName(this.series) + '</b>: <b>' + this.y + '</b><br/>' +
                                       '<span style="color:' + this.color + '">\u25CF</span> ' + 'Range: between <b>' + min + '</b> and <b>' + max + '</b><br/>' +
                                       '<span style="color:' + this.color + '">\u25CF</span> ' + dateMessage + '<br/>';
                            }
                        }
                        else
                        {
                         //   return '<span style="color:' + this.color + '">\u25CF</span><b> ' + this.series.name + '</b>: <b>' + this.y + '</b><br/>' +
                         //          '<span style="color:' + this.color + '">\u25CF</span> ' + message + '<br/>' +
                         //          '<span style="color:' + this.color + '">\u25CF</span> ' + dateMessage + '<br/>';
                            return '<span style="color:' + this.color + '">\u25CF</span><b> ' + seriesDisplayName(this.series) + '</b>: <b>' + this.y + '</b><br/>' +
                                '<span style="color:' + this.color + '">\u25CF</span> ' + dateMessage + '<br/>';
                        }
                    };

        function drawDiagramHighcharts()
        {
         /*   let primoasse = series.firstAxis;
            let secondoasse = series.secondAxis;
            series.firstAxis = secondoasse;
            series.secondAxis = primoasse;*/
            let deviceLabels = series.secondAxis.labels;
            let metricLabels = series.firstAxis.labels;
        //    let flippedChartSeriesObject = chartSeriesObject;
         //   let flippedChartSeriesObjDataLabels = chartSeriesObject;
            if (flipFlag === true) {
             //   flipSerie(metricLabels, deviceLabels);
             //   xAxisCategories = deviceLabels;
            }
            let yAxisText = null;
            if (seriesDataArray.length > 0) {
                yAxisText = seriesDataArray[0].metricValueUnit;
            }
            if (chartSeriesObject[0].data.length == -1) {
                //    chartSeriesObject.sort((a, b) => (b.data - a.data))   // DESC
            //    chartSeriesObject.sort((a, b) => (a.data - b.data))     // ASC
                chartSeriesObject = sortSingleSerie(chartSeriesObject, "asc");
            }
            if (sortSeriesStr != null && sortSeriesStr != "no") {
                followPointerFlag = true;
            }

            chartRef = Highcharts.chart('<?= $_REQUEST['name_w'] ?>_chartContainer', {
                chart: {
                    type: highchartsChartType,
                    backgroundColor: 'transparent',
                    //Funzione di applicazione delle soglie
                    events: {
                        load: onDraw,
                        redraw: onDraw
                    }
                },
                exporting: buildBarSeriesExportingOptions(
                    styleParameters,
                    "#<?= $_REQUEST['name_w'] ?>_chartContainer",
                    $,
                    function(open) {
                        <?= $_REQUEST['name_w'] ?>_clickExportState = open;
                    }
                ),
                //Non cancellare sennò ci mette il titolo di default
                title: {
                    text: ''
                },
                //Non cancellare sennò ci mette il sottotitolo di default
                subtitle: {
                    text: ''
                },

                xAxis: {
                    //categories: series.firstAxis.labels,
                    categories: xAxisCategories,
                    title: {
                        align: 'high',
                        offset: 20,
                    //    text: series.firstAxis.desc,
                        rotation: 0,
                        y: 5,
                        style: {
                            fontFamily: 'Montserrat',
                            fontSize: styleParameters.rowsLabelsFontSize + "px",
                            fontWeight: 'bold',
                            fontStyle: 'italic',
                            color: styleParameters.rowsLabelsFontColor,
                            "text-shadow": "1px 1px 1px rgba(0,0,0,0.25)"
                        }
                    },
                    labels: {
                       enabled: true,
                       useHTML: false,
                       // Categories stay technical keys (used by clicks and thresholds): translate only the shown text
                       formatter: function () {
                           var label = metricText.htmlLabel(rowParameters, this.value, flipFlag !== true);
                           return (label !== this.value) ? label : this.axis.defaultLabelFormatter.call(this);
                       },
                       /*formatter: function () {
                           var valueFormatted = this.value.replace(/ /g, '<br />');
                           return valueFormatted;

                           //this.chart.xAxis[0]

                           //return '<i class="fa fa-info-circle handPointer" style="font-size: ' + rowsLabelsFontSize + 'px; color: ' + rowsLabelsFontColor + '"></i> ' + valueFormatted;
                       },*/
                       style: {
                            fontFamily: 'Montserrat',
                            fontSize: styleParameters.rowsLabelsFontSize + "px",
                            fontWeight: 'bold',
                            color: styleParameters.rowsLabelsFontColor,
                            "text-shadow": "1px 1px 1px rgba(0,0,0,0.25)"
                        }
                    }
                },
                yAxis: {
                 //   min: 0,
                    gridZIndex: 0,
                    title: {
                    //    text: null
                        text: yAxisText
                    },
                    labels: {
                        overflow: 'justify',
                        style: {
                            fontFamily: 'Montserrat',
                            fontSize: styleParameters.colsLabelsFontSize + "px",
                            fontWeight: 'bold',
                            color: styleParameters.colsLabelsFontColor,
                            "text-shadow": "1px 1px 1px rgba(0,0,0,0.25)"
                        }
                    }
                },
                tooltip: {
                    followPointer: followPointerFlag,
                    style: {
                        fontFamily: 'Montserrat',
                        fontSize: 12 + "px",
                        color: 'black',
                        "text-shadow": "1px 1px 1px rgba(0,0,0,0.15)",
                        "z-index": 5
                    },
                    backgroundColor: {
                        linearGradient: [0, 0, 0, 60],
                        stops: [
                            [0, '#FFFFFF'],
                            [1, '#E0E0E0']
                        ]
                    },
                    formatter: function (tooltip) {
                        if (!metricText.enabled) return formatTooltipWithDisplayHeader(this, tooltip, rowParameters);
                        var item = this.points && this.points.length ? this.points[0] : this;
                        var key = item.key;
                        if (typeof key === 'string') item.key = metricText.htmlLabel(rowParameters, key, flipFlag !== true);
                        try { return tooltip.defaultFormatter.call(this, tooltip); }
                        finally { item.key = key; }
                    },
                    pointFormatter: drawDiagramPointFormatter
                },
                plotOptions: {
                    series: {
                        groupPadding: 0.1,
                        pointPadding: 0,
                        stacking: stackingOption,
                    /*    dataSorting: {
                            enabled: true,
                        //    sortKey: 'y',
                        }*/
                        point: {
                            events: {
                                mouseOver: function(jqEvent){
                                    if(styleParameters.enableCKEditor && styleParameters.enableCKEditor == "ckeditor" && code !== null) {
                                        this.graphic.element.style.cursor = 'pointer';
                                    }
                                },
                                click: function() {
                                    onBarPointClick(this.category, this.series.name);
                                }
                            }
                        }
                    },
                    bar: {
                        events: {
                            legendItemClick: function(){
                                if (styleParameters.enableCKEditor && styleParameters.enableCKEditor == "ckeditor" && code) {
                                    var selectedData = {};
                                    selectedData.event = "legendItemClick";
                                    selectedData.layers = [];
                                    selectedData.metrics = [];
                                    let selected = this.data[0].series.name;
                                    for (var m in this.data) {
                                        selectedData.metrics[m] = this.data[m].category;
                                    }
                                    for (var it in this.chart.legend.allItems) {
                                        selectedData.layers[it] = {};
                                        selectedData.layers[it].name = this.chart.legend.allItems[it].name;
                                        selectedData.layers[it].visible = this.chart.legend.allItems[it].visible;
                                        if (this.chart.legend.allItems[it].name == selected && this.chart.legend.allItems[it].visible == true) {   //FIX ME
                                            selectedData.layers[it].visible = false;
                                        }
                                        if (this.chart.legend.allItems[it].name == selected && this.chart.legend.allItems[it].visible == false) {
                                            selectedData.layers[it].visible = true;
                                        }
                                    }
                                    let j=1;
                                    if(sessionStorage.getItem("events") == null){

                                        var events = [];
                                        events.push("BarLegendClick1");
                                        sessionStorage.setItem("events", JSON.stringify(events));
                                    }
                                    else{
                                        var events = JSON.parse(sessionStorage.getItem("events"));
                                        for(var e in events){
                                            if(events[e].slice(0,14) == "BarLegendClick")
                                                j = j+1;
                                        }
                                        events.push("BarLegendClick" + j);
                                        sessionStorage.setItem("events", JSON.stringify(events));
                                    }

                                    let newId = "BarLegendClick"+j;
                                    $('#BIMenuCnt').append('<div id="'+newId+'" class="row" data-selected="false"></div>');
                                    $('#'+newId).append('<div class="col-md-12 orgMenuSubItemCnt">'+newId+'</div>' );
                                    $('#'+newId).on( "click", function() {
                                        var widgets = JSON.parse(sessionStorage.getItem("widgets"));
                                        var index = JSON.parse(sessionStorage.getItem("events")).indexOf(newId);
                                        for(var w in widgets){
                                            if(widgets[w] != null){
                                                $('body').trigger({
                                                    type: "reloadPreviousContent_"+widgets[w],
                                                    index: index
                                                });
                                            }
                                        }
                                    });
                                    $( '#'+newId ).mouseover(function() {
                                        $('#'+newId).css('cursor', 'pointer');
                                    });
                                    if (connections != null) {
                                        selectedData.connections = connections;
                                    }
                                    selectedDataJson = JSON.stringify(selectedData);
                                    try {
                                        execute_<?= $_REQUEST['name_w'] ?>(selectedDataJson);
                                    } catch(e) {
                                        console.log("Error in JS function from legend bar click on " + widgetName);
                                    }
                                }
                            }
                        }
                    },
                    column: {
                        events: {
                            legendItemClick: function(){
                                if (styleParameters.enableCKEditor && styleParameters.enableCKEditor == "ckeditor" && code) {
                                    var selectedData = {};
                                    selectedData.event = "legendItemClick";
                                    selectedData.layers = [];
                                    selectedData.metrics = [];
                                    let selected = this.data[0].series.name;
                                    for (var m in this.data) {
                                        selectedData.metrics[m] = this.data[m].category;
                                    }
                                    for (var it in this.chart.legend.allItems) {
                                        selectedData.layers[it] = {};
                                        selectedData.layers[it].name = this.chart.legend.allItems[it].name;
                                        selectedData.layers[it].visible = this.chart.legend.allItems[it].visible;
                                        if (this.chart.legend.allItems[it].name == selected && this.chart.legend.allItems[it].visible == true) {   //FIX ME
                                            selectedData.layers[it].visible = false;
                                        }
                                        if (this.chart.legend.allItems[it].name == selected && this.chart.legend.allItems[it].visible == false) {
                                            selectedData.layers[it].visible = true;
                                        }
                                    }                                    

                                    let j=1;
                                    if(sessionStorage.getItem("events") == null){

                                        var events = [];
                                        events.push("BarLegendClick1");
                                        sessionStorage.setItem("events", JSON.stringify(events));
                                    }
                                    else{
                                        var events = JSON.parse(sessionStorage.getItem("events"));
                                        for(var e in events){
                                            if(events[e].slice(0,14) == "BarLegendClick")
                                                j = j+1;
                                        }
                                        events.push("BarLegendClick" + j);
                                        sessionStorage.setItem("events", JSON.stringify(events));
                                    }

                                    let newId = "BarLegendClick"+j;
                                    $('#BIMenuCnt').append('<div id="'+newId+'" class="row" data-selected="false"></div>');
                                    $('#'+newId).append('<div class="col-md-12 orgMenuSubItemCnt">'+newId+'</div>' );
                                    $('#'+newId).on( "click", function() {
                                        var widgets = JSON.parse(sessionStorage.getItem("widgets"));
                                        var index = JSON.parse(sessionStorage.getItem("events")).indexOf(newId);
                                        for(var w in widgets){
                                            if(widgets[w] != null){
                                                $('body').trigger({
                                                    type: "reloadPreviousContent_"+widgets[w],
                                                    index: index
                                                });
                                            }
                                        }
                                    });
                                    $( '#'+newId ).mouseover(function() {
                                        $('#'+newId).css('cursor', 'pointer');
                                    });
                                    if (connections != null) {
                                        selectedData.connections = connections;
                                    }
                                    selectedDataJson = JSON.stringify(selectedData);
                                    try {
                                        execute_<?= $_REQUEST['name_w'] ?>(selectedDataJson);
                                    } catch(e) {
                                        console.log("Error in JS function from legend bar click on " + widgetName);
                                    }
                                }
                            }
                        }
                    }
                },
                legend: {
                    useHTML: false,
                    labelFormatter: function () {
                        if (checkManualLabels(rowParameters) && styleParameters.groupByAttr == "value name") {
                            var label = findBarSingleLabel(rowParameters, this.name, styleParameters.groupByAttr);
                            return label === this.name ? seriesDisplayName(this) : getMetricDisplayLabel(rowParameters, label);
                        } else {
                            return seriesDisplayName(this);
                        }
                    },
                    layout: 'horizontal',
                    align: 'center',
                    verticalAlign: 'bottom',
                    floating: false,
                    borderWidth: 0,
                    itemDistance: 24,
                    backgroundColor: 'transparent',
                    shadow: false,
                    //width: legendWidth,
                    symbolPadding: 5,
                    symbolWidth: 5,
                    itemStyle: {
                        fontFamily: 'Montserrat',
                        fontSize: styleParameters.legendFontSize + "px",
                        color: styleParameters.legendFontColor,
                        "text-align": "center",
                        "text-shadow": "1px 1px 1px rgba(0,0,0,0.25)"
                    }
                },
                credits: {
                    enabled: false
                },
                series: chartSeriesObject
              /*  series: [{
                    dataSorting: {
                        enabled: true,
                        sortKey: 'data'
                    },
                    data: chartSeriesObject
                }]*/
            });
            if (sortSeriesStr != null && sortSeriesStr != "no") {
                chartRef.update({
                    tooltip: {
                        positioner: function(labelWidth, labelHeight, point) {
                            if (styleParameters.chartType != "horizontal") {
                                var tooltipX = point.plotX - labelWidth/3;
                                var tooltipY = point.plotY - labelHeight;
                                return {
                                    x: tooltipX,
                                    y: tooltipY
                                };
                            } else {
                                if (sortSeriesStr != "ascendent") {
                                    return {
                                        x: point.plotX,
                                        y: point.plotY + labelHeight/2
                                    };
                                } else {
                                    return {
                                        x: point.plotX,
                                        y: point.plotY - labelHeight/2
                                    };
                                }
                            }
                        }
                    }
                });
            }
            metricText.refreshChart(chartRef, rowParameters);
        }

        function populateWidget(fromCode, dateChoice, showContentOnLoad) {
            if (showContentOnLoad != null && showContentOnLoad == "no") {
                return;
            }
			 //console.log('fromCode: '+fromCode);
			var fromDate = null;
			//if ((fromCode != null)&&(fromCode != '')){
            if (styleParameters.calendarM == 'yes' && dateChoice && dateChoice != ''){
				date = new Date(dateChoice);
				 var y = date.getFullYear();
				 var m = date.getMonth() + 1; 
					if (m < 10){
						m = '0' +m;
					}				 
				 var d = date.getDate();
				 if (d < 10){
						d = '0' +d;
					}	
				 var h = date.getHours();
				 if (h < 10){
						h = '0' +h;
					}
				 var s = date.getMinutes();
				 if (s < 10){
						s = '0' +s;
					}
				 fromDate = y +'-'+m+'-'+d+'T'+h+':'+s+':00';
				 //console.log(fromDate);
			}
            if (fromDate != null) {
                setupLoadingPanel(widgetName, widgetContentColor, true);
            }

            seriesDataArray = [];

            let aggregationFlag = false;
            if (rowParameters != null) {
                if (rowParameters[0] != null && (rowParameters[0].metricHighLevelType == "Sensor" || rowParameters[0].metricHighLevelType == "MyKPI" || rowParameters[0].metricHighLevelType == "IoT Device Variable" || rowParameters[0].metricHighLevelType == "Data Table Variable" || rowParameters[0].metricHighLevelType == "Mobile Device Variable")) {
                    aggregationFlag = true;
                }
            }

            if (metricName === 'AggregationSeries' || aggregationFlag === true || nrMetricType != null) {
                if (rowParameters) {
                    //   rowParameters = JSON.parse(rowParameters);
                    aggregationGetData = [];
                    getDataFinishCount = 0;
                    var editLabels = styleParameters.editDeviceLabels;

                    for (var i = 0; i < rowParameters.length; i++) {
                        aggregationGetData[i] = false;
                    }

                    for (var i = 0; i < rowParameters.length; i++) {
                        let dataOrigin = rowParameters[i].metricHighLevelType;
                        switch (dataOrigin) {
                            case "KPI":
                                index = i;
                                $.ajax({
                                    url: "../controllers/aggregationSeriesProxy.php",
                                    type: "POST",
                                    data:
                                        {
                                            dataOrigin: JSON.stringify(rowParameters[i]),
                                            index: i
                                        },
                                    async: true,
                                    dataType: 'json',
                                    success: function (data) {
                                        aggregationGetData[data.index] = data;
                                        getDataFinishCount++;

                                        //Popoliamo il widget quando sono arrivati tutti i dati
                                        if (getDataFinishCount === rowParameters.length) {
                                            series = buildSeriesFromAggregationData();

                                            widgetHeight = parseInt($("#<?= $_REQUEST['name_w'] ?>_chartContainer").height() + 25);

                                            chartSeriesObject = getChartSeriesObject(series);
                                            legendWidth = $("#<?= $_REQUEST['name_w'] ?>_content").width();
                                            xAxisCategories = getXAxisCategories(series, widgetHeight);

                                            if (firstLoad !== false) {
                                                showWidgetContent(widgetName);
                                                $('#<?= $_REQUEST['name_w'] ?>_noDataAlert').hide();
                                                $("#<?= $_REQUEST['name_w'] ?>_chartContainer").show();
                                                $("#<?= $_REQUEST['name_w'] ?>_table").show();
                                            } else {
                                                elToEmpty.empty();
                                                $('#<?= $_REQUEST['name_w'] ?>_noDataAlert').hide();
                                                $("#<?= $_REQUEST['name_w'] ?>_chartContainer").show();
                                                $("#<?= $_REQUEST['name_w'] ?>_table").show();
                                            }

                                            drawDiagram();
                                        }
                                    },
                                    error: function (errorData) {
                                        metricData = null;
                                        console.log("Error in data retrieval");
                                        console.log(JSON.stringify(errorData));
                                        showWidgetContent(widgetName);
                                        $("#<?= $_REQUEST['name_w'] ?>_chartContainer").hide();
                                        $("#<?= $_REQUEST['name_w'] ?>_table").hide();
                                        $('#<?= $_REQUEST['name_w'] ?>_noDataAlert').show();
                                    }
                                });
                                break;

                            case "IoT Device Variable":
                            case "Data Table Variable":
                            case "Mobile Device Variable":
                            case "Sensor":
                                var timeRange = null;
                                var urlToCall = "";
                                var xlabels = [];
                                let smUrl = "";
								var fromDate_url = '';
								if (fromDate != null){
									fromDate_url = '&toTime='+fromDate;
								}
                                if (rowParameters[i].metricId.split("serviceUri=").length > 1) {
                                    smUrl = "<?= $superServiceMapProxy ?>/api/v1/?serviceUri=" + rowParameters[i].metricId.split("serviceUri=")[1]+fromDate_url;
                                } else {
                                    smUrl = "<?= $superServiceMapProxy ?>/api/v1/?serviceUri=" + rowParameters[i].metricId+fromDate_url;
                                }
                                //    metricType = "Float";

                                if ("<?= $_REQUEST['timeRange']?>") {
                                    if ("<?= $_REQUEST['timeRange'] ?>" != 'last' && "<?= $_REQUEST['timeRange'] ?>" != "") {
                                        /*  switch("<?= $_REQUEST['timeRange'] ?>") {
                                                case "4 Ore":
                                                    timeRange = "fromTime=4-hour";
                                                    break;

                                                case "12 Ore":
                                                    timeRange = "fromTime=12-hour";
                                                    break;

                                                case "Giornaliera":
                                                    timeRange = "fromTime=1-day";
                                                    break;

                                                case "Settimanale":
                                                    timeRange = "fromTime=7-day";
                                                    break;

                                                case "Mensile":
                                                    timeRange = "fromTime=30-day";
                                                    break;

                                                case "Annuale":
                                                    timeRange = "fromTime=365-day";
                                                    break;
                                            }   */

                                        urlToCall = smUrl + "&" + timeRange;
                                    } else {
                                        urlToCall = smUrl;
                                    }
                                } else {
                                    urlToCall = smUrl;
                                }

                                getSmartCitySensorValues(rowParameters, i, smUrl, null, true, function (extractedData) {

                                    if (extractedData) {
                                        seriesDataArray.push(extractedData);
                                    } else {
                                        console.log("Dati Smart City non presenti");
                                        seriesDataArray.push(undefined);
                                    }
                                    //if (endFlag === true) {
                                    // Alla fine quando si arriva all'ultimo record ottenuto dalle varie chiamate asincrone
                                    if (rowParameters.length === seriesDataArray.length) {
                                        // DO FINAL SERIALIZATION
                                        serializeAndDisplay(rowParameters, seriesDataArray, editLabels, groupByAttr, fromCode);
                                    }

                                });
                                break;

                            case "Dynamic":
                                let extractedData = {};
                                extractedData.value = rowParameters[i].value;
                                extractedData.metricType = rowParameters[i].metricType;
                                extractedData.metricId = rowParameters[i].metricId;
                                extractedData.metricName = rowParameters[i].metricName;
                                extractedData.measuredTime = rowParameters[i].measuredTime;
                                extractedData.metricValueUnit = rowParameters[i].metricValueUnit;

                                seriesDataArray.push(extractedData);

                                if (rowParameters.length === seriesDataArray.length) {
                                    // DO FINAL SERIALIZATION
                                    serializeAndDisplay(rowParameters, seriesDataArray, editLabels, groupByAttr, fromCode)
                                }

                                break;

                            case "MyKPI":
							
								var fromDate_url = null;
								if (fromDate != null){
									fromDate_url = '&to='+fromDate;
								}
                                //    var convertedData = getMyKPIValues(rowParameters[i].metricId);
                                let aggregationCell = [];
                                var xlabels = [];
                                let kpiMetricName = rowParameters[i].metricName;
                                let kpiMetricType = rowParameters[i].metricType;
                                if (rowParameters[i].metricId.includes("datamanager/api/v1/poidata/")) {
                                    rowParameters[i].metricId = rowParameters[i].metricId.split("datamanager/api/v1/poidata/")[1];
                                }
                                getMyKPIValues(rowParameters, i, fromDate_url, 1, function (extractedData) {

                                    if (extractedData) {
                                        seriesDataArray.push(extractedData);
                                    } else {
                                        console.log("Dati Smart City non presenti");
                                        seriesDataArray.push(undefined);
                                    }
                                    //if (endFlag === true) {
                                    // Alla fine quando si arriva all'ultimo record ottenuto dalle varie chiamate asincrone
                                    if (rowParameters.length === seriesDataArray.length) {
                                        // DO FINAL SERIALIZATION
                                        serializeAndDisplay(rowParameters, seriesDataArray, editLabels, groupByAttr, fromCode)
                                    }

                                });
                                break;

                        }
                    }
                }
            } else {
                $.ajax({
                    url: getMetricDataUrl,
                    type: "GET",
                    data: {"IdMisura": [idMetric]},
                //    data: {"IdMisura": [widgetData.params.id_metric]},
                    async: true,
                    dataType: 'json',
                    success: function (data) {
                        metricData = data;
                        $("#" + widgetName + "_loading").css("display", "none");

                        if (metricData.data.length !== 0) {
                            metricType = metricData.data[0].commit.author.metricType;
                            series = JSON.parse(metricData.data[0].commit.author.series);

                            widgetHeight = parseInt($("#<?= $_REQUEST['name_w'] ?>_chartContainer").height() + 25);

                            chartSeriesObject = getChartSeriesObject(series);
                            legendWidth = $("#<?= $_REQUEST['name_w'] ?>_content").width();
                            xAxisCategories = getXAxisCategories(series, widgetHeight);

                            if (firstLoad !== false) {
                                showWidgetContent(widgetName);
                                $('#<?= $_REQUEST['name_w'] ?>_noDataAlert').hide();
                                $("#<?= $_REQUEST['name_w'] ?>_chartContainer").show();
                                $("#<?= $_REQUEST['name_w'] ?>_table").show();
                            } else {
                                elToEmpty.empty();
                                $('#<?= $_REQUEST['name_w'] ?>_noDataAlert').hide();
                                $("#<?= $_REQUEST['name_w'] ?>_chartContainer").show();
                                $("#<?= $_REQUEST['name_w'] ?>_table").show();
                            }

                            drawDiagram();
                        } else {
                            showWidgetContent(widgetName);
                            $("#<?= $_REQUEST['name_w'] ?>_chartContainer").hide();
                            $("#<?= $_REQUEST['name_w'] ?>_table").hide();
                            $('#<?= $_REQUEST['name_w'] ?>_noDataAlert').show();
                        }
                    },
                    error: function (errorData) {
                        metricData = null;
                        console.log("Error in data retrieval");
                        console.log(JSON.stringify(errorData));
                        showWidgetContent(widgetName);
                        $("#<?= $_REQUEST['name_w'] ?>_chartContainer").hide();
                        $("#<?= $_REQUEST['name_w'] ?>_table").hide();
                        $('#<?= $_REQUEST['name_w'] ?>_noDataAlert').show();
                    }
                });
            }
        }
        
        //Metodo di aggiunta dei tasti info, di disegno delle soglie e di completamento dei dropdown delle legende
        function onDraw()
        {
            if (sortSeriesStr != null && sortSeriesStr != "no" && this.series[0].points.length > 0) {
                sortedSeries = sortMultiSerieForBarCharts(this.series, sortSeriesStr, chartType);
            }

            var dropDownElement, infoIcon, l = null;
            //Gestori della pressione del pulsante info per i campi    
            $('#<?= $_REQUEST['name_w'] ?>_chartContainer i.fa-info-circle[data-axis=x]').on("click", showModalFieldsInfoFirstAxis);
            
            //Append degli elementi info alle label della legenda
            if((infoJson !== null)&&((metricNameFromDriver === "undefined")||(metricNameFromDriver === undefined)||(metricNameFromDriver === "null")||(metricNameFromDriver === null)))
            {
                var count = 0;
                $('#<?= $_REQUEST['name_w'] ?>_chartContainer').find('div.highcharts-legend .highcharts-legend-item span').each(function() 
                {
                    label = $(this).html();
                    id = label.replace(/\s/g, '_');
                    singleInfo = infoJson.secondAxis[id]; 

                    if((singleInfo !== '')&&($(this).find('i.fa-info-circle').length !== 0))
                    {
                        infoIcon = '  <i class="fa fa-info-circle handPointer" data-axis="y" data-label="' + $(this).html() + '" style="font-size: ' + styleParameters.rowsLabelsFontSize + 'px; color: ' + styleParameters.rowsLabelsFontColor + '"></i>';
                        $(this).append(infoIcon);
                        count++;
                    }
                });
                
                if(count > 0)
                {
                    legendItemClickValue = false;
                }
                else
                {
                    legendItemClickValue = true;
                }
            }
            
            $('#<?= $_REQUEST['name_w'] ?>_chartContainer i.fa-info-circle[data-axis=y]').off("click");
            $('#<?= $_REQUEST['name_w'] ?>_chartContainer i.fa-info-circle[data-axis=y]').on("click", showModalFieldsInfoSecondAxis);
            
            var thresholdObject = null;
            
            switch(chartType)
            {
                case 'horizontal':
                    var ticks = this.xAxis[0].ticks,
                    tick, i;

                    var xVal, xPix = null;   
                    var y0, y1, ya, yb, l, halfL, labelL, halfLabelL, labelX, labelY, labelText, labelObj, margin = null; 

                    var tickPositions = this.xAxis[0].tickPositions;
                    var tickAmount = this.xAxis[0].tickAmount;
                    
                    var tickPositions = this.xAxis[0].tickPositions;
                    ya = this.xAxis[0].toPixels(tickPositions[0]);
                    yb = this.xAxis[0].toPixels(tickPositions[1]);
                    l = Math.abs(yb - ya);

                    for(var i = 0; i < tickPositions.length; i++)
                    {
                        if(i < tickPositions.length - 1)
                        {
                            y0 = this.xAxis[0].toPixels(tickPositions[parseInt(i)]);
                            y1 = this.xAxis[0].toPixels(tickPositions[parseInt(i+1)]);
                        }
                        else
                        {
                            y0 = this.xAxis[0].toPixels(tickPositions[parseInt(i)]);
                            y1 = y0 + l;
                        }

                        halfL = l / 2;
                        margin = l * 0.1;

                        y0 = y0 - halfL + margin;
                        y1 = y1 - halfL - margin;

                        if((thresholdsJson !== null)&&(thresholdsJson !== undefined)&&(thresholdsJson !== 'undefined')&&(groupByAttr == thresholdsJson.thresholdObject.target)&&((metricNameFromDriver === "undefined")||(metricNameFromDriver === undefined)||(metricNameFromDriver === "null")||(metricNameFromDriver === null)))
                        {
                            thresholdObject = thresholdsJson.thresholdObject.firstAxis.fields[i].thrSeries;
                            
                            if(thresholdObject.length > 0)
                            {
                                for(var j = 0; j < thresholdObject.length; j++)
                                {
                                    xVal = thresholdObject[j].max;
                                    xPix = this.yAxis[0].toPixels(xVal);
                                    
                                    this.renderer.path(['M',xPix,y0,'L',xPix, y1])
                                    .attr({
                                        'stroke-width': 1,
                                        'stroke-linecap' : 'square',
                                        'stroke-dasharray' : '6,3', 
                                        stroke: thresholdObject[j].color,
                                        id: 'thr' + i + j,
                                        zIndex: 4
                                    }).add();

                                    //Calcolo empirico della larghezza di ogni label: una parola di 4 caratteri è larga 30px, quindi ogni carattere 7.5px
                                    if(thresholdObject[j].desc !== "")
                                    {
                                        labelText = thresholdObject[j].desc;
                                    }
                                    else
                                    {
                                        labelText = thresholdObject[j].max;
                                    }

                                    labelL = 7.5*labelText.length;
                                    halfLabelL = labelL / 2;

                                    //Algoritmo empirico per il calcolo della posizione della label in base alla sua larghezza
                                    if(labelText.length <= 4)
                                    {
                                        labelX = xPix - labelL - 6;
                                    }
                                    else if(labelText.length <= 6)
                                    {
                                        labelX = xPix - labelL - 3;
                                    }
                                    else if(labelText.length <= 7)
                                    {
                                        labelX = xPix - labelL - 1;
                                    }
                                    else
                                    {
                                        labelX = xPix - labelL + 8;
                                    }

                                    labelY = y0 - 4;

                                    labelObj = this.renderer.label(labelText, labelX, labelY, 'rect', labelX, labelY, false, true)
                                    .css({
                                        color: 'black',
                                        fontFamily: 'Montserrat',
                                        fontSize: 10 + "px",
                                        fontWeight: 'bold',
                                        fontStyle: 'italic',
                                        "textOutline": "1px 1px contrast",
                                        "text-shadow": "1px 1px 1px rgba(0,0,0,0.25)"
                                    }).attr({
                                        stroke: thresholdObject[j].color,
                                        fill: thresholdObject[j].color,
                                        zIndex: 3
                                    }).add();
                                }
                            }
                            else
                            {
                                //console.log("Nessuna soglia, vettore esistente ma vuoto (bug)");
                            }
                        }
                        else
                        {
                            //console.log("Nessuna soglia, thresholdsJson nullo");
                        }
                    }
                    break;
                    
                case 'vertical':
                    var ticks = this.xAxis[0].ticks;   
                    var yVal, yPix, tick, i, x0, x1, l, halfL, labelL, halfLabelL, labelX, labelY, labelText, labelObj, margin = null; 

                    var tickPositions = this.xAxis[0].tickPositions;

                    if(tickPositions) {
                        for (var i = 0; i < tickPositions.length; i++) {
                            if (i < tickPositions.length - 1) {
                                x0 = this.xAxis[0].toPixels(tickPositions[parseInt(i)]);
                                x1 = this.xAxis[0].toPixels(tickPositions[parseInt(i + 1)]);
                                l = Math.abs(x1 - x0);
                            } else {
                                x0 = this.xAxis[0].toPixels(tickPositions[parseInt(i)]);
                                x1 = x0 + l;
                            }

                            halfL = l / 2;
                            margin = l * 0.1;

                            x0 = x0 - halfL + margin;
                            x1 = x1 - halfL - margin;

                            if ((thresholdsJson !== null) && (thresholdsJson !== undefined) && (thresholdsJson !== 'undefined') && (groupByAttr == thresholdsJson.thresholdObject.target) && ((metricNameFromDriver === "undefined") || (metricNameFromDriver === undefined) || (metricNameFromDriver === "null") || (metricNameFromDriver === null))) {
                                console.log("THR: " + thresholdsJson);

                                thresholdObject = thresholdsJson.thresholdObject.firstAxis.fields[i].thrSeries;
                                if (thresholdObject.length > 0) {
                                    //console.log("Soglie applicabili: " + JSON.stringify(thresholdObject));

                                    for (var j = 0; j < thresholdObject.length; j++) {
                                        yVal = thresholdObject[j].max;

                                        yPix = this.yAxis[0].toPixels(yVal);//Funziona bene: traduci così i valor reali delle soglie!!!

                                        this.renderer.path(['M', x0, yPix, 'L', x1, yPix])
                                            .attr({
                                                'stroke-width': 1,
                                                'stroke-linecap': 'square',
                                                'stroke-dasharray': '6,3',
                                                stroke: thresholdObject[j].color,
                                                id: 'thr' + i + j,
                                                zIndex: 4
                                            }).add();

                                        //Calcolo empirico della larghezza di ogni label: una parola di 4 caratteri è larga 30px, quindi ogni carattere 7.5px
                                        if (thresholdObject[j].desc !== "") {
                                            labelText = thresholdObject[j].desc;
                                        } else {
                                            labelText = thresholdObject[j].max;
                                        }

                                        labelL = 7.5 * labelText.length;
                                        halfLabelL = labelL / 2;

                                        //Algoritmo empirico per il calcolo della posizione della label in base alla sua larghezza
                                        if (labelText.length <= 4) {
                                            labelY = yPix + labelL + 6;
                                        } else if (labelText.length <= 6) {
                                            labelY = yPix + labelL + 3;
                                        } else if (labelText.length <= 7) {
                                            labelY = yPix + labelL + 1;
                                        } else {
                                            labelY = yPix + labelL - 8;
                                        }

                                        labelX = x0 - 5;

                                        labelObj = this.renderer.label(labelText, labelX, labelY, 'rect', labelX, labelY, false, true)
                                            .css({
                                                color: 'black',
                                                fontFamily: 'Montserrat',
                                                fontSize: 10 + "px",
                                                fontWeight: 'bold',
                                                fontStyle: 'italic',
                                                "textOutline": "1px 1px contrast",
                                                "text-shadow": "1px 1px 1px rgba(0,0,0,0.25)"
                                            }).attr({
                                                stroke: thresholdObject[j].color,
                                                fill: thresholdObject[j].color,
                                                zIndex: 3,
                                                rotation: 270
                                            }).add();
                                    }
                                } else {
                                    //console.log("Nessuna soglia, vettore esistente ma vuoto (bug)");
                                }
                            } else {
                                //console.log("Nessuna soglia, thresholdsJson nullo");
                            }
                        }
                    }
                    break;
                    
                 
                case 'horizontalStacked':
                    var tickPositions = this.xAxis[0].tickPositions;
                    var y0 = this.xAxis[0].toPixels(tickPositions[0]);
                    var y1 = this.xAxis[0].toPixels(tickPositions[1]);
                    l = Math.abs(y1 - y0);
                    //Non disegnamo soglie in questo caso
                    break;
                    
                case 'verticalStacked':
                    //Non disegnamo soglie in questo caso
                    break;    
                    
                default:    
                    break;
            }
            
            var index = 0;
            var distanceFromTop, distanceFromBottom, legendHeight, dropClass = null;
            var wHeight = $("#<?= $_REQUEST['name_w'] ?>_div").height();
            
            //Applicazione dei menu a comparsa sulle labels che hanno già ricevuto il caret (freccia) dall'esecuzione del metodo getXAxisCategories
            if((thresholdsJson !== null)&&(thresholdsJson !== undefined)&&(thresholdsJson !== 'undefined')&&(groupByAttr == thresholdsJson.thresholdObject.target)&&((metricNameFromDriver === "undefined")||(metricNameFromDriver === undefined)||(metricNameFromDriver === "null")||(metricNameFromDriver === null)))
            {
                thresholdsJson.thresholdObject.firstAxis.fields.forEach(function(field)
                {
                    field.thrSeries.forEach(function(range) 
                    {
                        if(range.desc !== '')
                        {
                            dropDownElement = $('<li><a href="#"><div style="width: 15px; height: 15px; border: none; float: left; background-color: ' + range.color + '"></div>&nbsp;' + range.min + ' <i class="fa fa-arrows-h"></i> ' + range.max + '&nbsp;&nbsp;<b>' + range.desc + '</b></a></li>');
                        }
                        else
                        {
                            dropDownElement = $('<li><a href="#"><div style="width: 15px; height: 15px; border: none; float: left; background-color: ' + range.color + '"></div>&nbsp;&nbsp;' + range.min + ' <i class="fa fa-arrows-h"></i> ' + range.max + '</a></li>');
                        }

                        dropDownElement.css("font", "bold 10px Montserrat");
                        dropDownElement.find("i").css("font-size", "12px");
                        $("#<?= $_REQUEST['name_w'] ?>_chartContainer div.highcharts-xaxis-labels span[opacity='1']").eq(index).find("div.thrLegend ul").append(dropDownElement);
                    });

                    switch(chartType)
                    {
                        case 'vertical': case 'verticalStacked':
                            dropClass = 'dropup';
                            break;

                        case 'horizontal': case 'horizontalStacked':
                            legendHeight = parseInt(field.thrSeries.length*20 + 10);
                            distanceFromTop = parseInt(25 + parseInt(parseInt(index)*l) + parseInt(l/2));
                            distanceFromBottom = wHeight - distanceFromTop;

                            if(distanceFromBottom <= legendHeight)
                            {
                                dropClass = 'dropup';
                            }
                            else
                            {
                                dropClass = 'dropdown';
                            }
                            break;
                    }
                    
                    $("#<?= $_REQUEST['name_w'] ?>_chartContainer div.highcharts-xaxis-labels span[opacity='1']").eq(index).find("div.thrLegend").addClass(dropClass);
                    index++;
                });
            }
        }
        
        function getXAxisCategories(series, widgetHeight)
        {
            var finalLabels, label, newLabel, id, singleInfo, dropClass, legendHeight = null;
            var isSimpleLabel = true;
            
            infoJson = null;
            
            finalLabels = [];
            
            if((thresholdsJson !== null)&&(thresholdsJson !== undefined)&&(thresholdsJson !== thresholdsJson.thresholdObject.target)&&(groupByAttr == thresholdsJson.thresholdObject.target)&&((metricNameFromDriver === "undefined")||(metricNameFromDriver === undefined)||(metricNameFromDriver === "null")||(metricNameFromDriver === null)))
            {
                var thresholdObject = thresholdsJson.thresholdObject; 
            }
            
            if(series !== null)
            {
                for(var i = 0; i < series.firstAxis.labels.length; i++)
                {
                    if(infoJson !== null)
                    {
                        label = series.firstAxis.labels[i];
                        id = label.replace(/\s/g, '_');
                        
                        singleInfo = infoJson.firstAxis[id];
                        
                        //Aggiunta pulsante info
                        
                        //if(singleInfo !== '')
                        if((singleInfo !== '')&&((metricNameFromDriver === "undefined")||(metricNameFromDriver === undefined)||(metricNameFromDriver === "null")||(metricNameFromDriver === null)))
                        {
                            //Aggiunta legenda sulle soglie
                            if((metricNameFromDriver === "undefined")||(metricNameFromDriver === undefined)||(metricNameFromDriver === "null")||(metricNameFromDriver === null))
                            {
                                if((thresholdsJson !== null)&&(thresholdsJson !== undefined)&&(thresholdsJson !== 'undefined'))
                                {
                                    if(thresholdsJson.thresholdObject.firstAxis.fields[i].thrSeries.length > 0)
                                    {
                                        newLabel = '<i class="fa fa-info-circle handPointer" data-axis="x" data-label="' + label + '" style="font-size: ' + styleParameters.rowsLabelsFontSize + 'px; color: ' + styleParameters.rowsLabelsFontColor + '"></i>  ' +
                                            '<div style="display: inline" class="thrLegend">' + 
                                            '<a href="#" data-toggle="dropdown" style="text-decoration: none; font-size: ' + styleParameters.rowsLabelsFontSize + ' ; color: ' + styleParameters.rowsLabelsFontColor + ';" class="dropdown-toggle"><span class="inline">' + label + '</span><b class="caret"></b></a>' + 
                                                '<ul class="dropdown-menu thrLegend">' +
                                                '</ul>' +
                                            '</div>';
                                    }
                                    else
                                    {
                                        newLabel = '<i class="fa fa-info-circle handPointer" data-axis="x" data-label="' + label + '" style="font-size: ' + styleParameters.rowsLabelsFontSize + 'px; color: ' + styleParameters.rowsLabelsFontColor + '"></i> <span>' + label + '</span>';
                                    }
                                }
                                else
                                {
                                    newLabel = '<i class="fa fa-info-circle handPointer" data-axis="x" data-label="' + label + '" style="font-size: ' + styleParameters.rowsLabelsFontSize + 'px; color: ' + styleParameters.rowsLabelsFontColor + '"></i> <span>' + label + '</span>';
                                }
                            }
                            else
                            {
                                newLabel = '<i class="fa fa-info-circle handPointer" data-axis="x" data-label="' + label + '" style="font-size: ' + styleParameters.rowsLabelsFontSize + 'px; color: ' + styleParameters.rowsLabelsFontColor + '"></i> <span>' + label + '</span>';
                            }
                        }
                        else
                        {
                            //Aggiunta legenda sulle soglie
                            if((metricNameFromDriver === "undefined")||(metricNameFromDriver === undefined)||(metricNameFromDriver === "null")||(metricNameFromDriver === null))
                            {
                                if((thresholdsJson !== null)&&(thresholdsJson !== undefined)&&(thresholdsJson !== 'undefined'))
                                {
                                    if(thresholdsJson.thresholdObject.firstAxis.fields[i].thrSeries.length > 0)
                                    {
                                        newLabel = '<div style="display: inline" class="thrLegend">' + 
                                            '<a href="#" data-toggle="dropdown" style="text-decoration: none; font-size: ' + styleParameters.rowsLabelsFontSize + ' ; color: ' + styleParameters.rowsLabelsFontColor + ';" class="dropdown-toggle"><span class="inline">' + label + '</span><b class="caret"></b></a>' + 
                                                '<ul class="dropdown-menu">' +
                                                '</ul>' +
                                            '</div>';
                                    }
                                    else
                                    {
                                        newLabel = label;
                                    }
                                }
                                else
                                {
                                    newLabel = label;
                                }
                            }
                            else
                            {
                                newLabel = label;
                            }
                        }
                        
                        //Aggiunta nuova label al vettore delle labels
                        finalLabels[i] = newLabel;
                    }
                }
            }
            return finalLabels;
        }
        
        function resizeWidget()
	{
            setWidgetLayout(hostFile, widgetName, widgetContentColor, widgetHeaderColor, widgetHeaderFontColor, showHeader, headerHeight, hasTimer);
            SnapChart.resize('#<?= $_REQUEST['name_w'] ?>_chartContainer'); // patches-echarts: was .highcharts().reflow()
	}
        
        function buildSeriesFromAggregationData()
        {
            var seriesObj = {  
                firstAxis:{  
                   //desc:"Metrics",
                   desc:"value type",
                   labels:[]
                },
                secondAxis:{  
                //   "desc":"Values",
                   "desc":"value name",
                   "labels":[],
                   "series":[]
                }
             };
             
             for(var i = 0; i < aggregationGetData.length; i++)
             {
                 switch(aggregationGetData[i].metricHighLevelType)
                 {
                    case "KPI":
                        seriesObj.secondAxis.labels[i] = aggregationGetData[i].metricShortDesc;
                        var roundedVal = null;
                        if((aggregationGetData[i].metricType === "Percentuale")||(pattern.test(aggregationGetData[i].metricType)))
                        {
                            roundedVal = parseFloat(JSON.parse(aggregationGetData[i].data).value_perc1);
                            roundedVal = Number(roundedVal.toFixed(2));
                            seriesObj.secondAxis.series[i] = [roundedVal];
                        }
                        else
                        {
                            switch(aggregationGetData[i].metricType)
                            {
                                case "Intero":
                                    seriesObj.secondAxis.series[i] = [parseInt(JSON.parse(aggregationGetData[i].data).value_num)];
                                    break;

                                case "Float":
                                    roundedVal = parseFloat(JSON.parse(aggregationGetData[i].data).value_num);
                                    roundedVal = Number(roundedVal.toFixed(2));
                                    seriesObj.secondAxis.series[i] = [roundedVal];
                                    break;
                                
                                //I testuali NON li aggiungiamo al grafico
                                default:
                                    break;
                            }
                        }
                        break;
                    
                    //Poi si aggiungeranno altri casi
                    default:
                        break;
                 }
            }
            return seriesObj; 
        }

        function flipSerie(metricLabels, deviceLabels) {

            let newSerie = [];
            let flippedChartSeriesObject = [];
            xAxisCategories = deviceLabels;
            for (let i = 0; i < metricLabels.length; i++) {
                newSerie[i] = [];
                for (let j = 0; j < deviceLabels.length; j++) {

                    newSerie[i].push(series.secondAxis.series[j][i]);

                }
            }
            /*    series.firstAxis.series = [];
                series.firstAxis.series.push(newSerie);
                series.secondAxis.series = [];*/
            for (let i = 0; i < metricLabels.length; i++) {
                flippedChartSeriesObject[i] = [];
                flippedChartSeriesObject[i].name = metricLabels[i];
                flippedChartSeriesObject[i].data = newSerie[i];
                flippedChartSeriesObject[i].dataLabels = chartSeriesObject[0].dataLabels;
            }
            chartSeriesObject = flippedChartSeriesObject;

        }

        //Fine definizioni di funzione  
		$(document).off('resetContent_' + widgetName);
        $(document).on('resetContent_' + widgetName, function(){
            $.ajax({
                url: "../controllers/getWidgetParams.php",
                type: "GET",
                data: {
                    widgetName: "<?= $_REQUEST['name_w'] ?>"
                },
                async: true,
                dataType: 'json',
                success: function(widgetData)
                {
                    rowParameters = JSON.parse(widgetData.params.rowParameters);
                    populateWidget();
                },
                error: function(errorData)
                {
                    console.log("Error in widget params retrieval");
                    console.log(JSON.stringify(errorData));
                    showWidgetContent(widgetName);
                    $("#<?= $_REQUEST['name_w'] ?>_chartContainer").hide();
                    $("#<?= $_REQUEST['name_w'] ?>_table").hide(); 
                    $('#<?= $_REQUEST['name_w'] ?>_noDataAlert').show();
                }
            });
        });
        $(document).off('changeMetricFromButton_' + widgetName);
        $(document).on('changeMetricFromButton_' + widgetName, function(event) 
        {
            if((event.targetWidget === widgetName) && (event.newMetricName !== "noMetricChange"))
            {
                clearInterval(countdownRef); 
                $("#<?= $_REQUEST['name_w'] ?>_content").hide();
                <?= $_REQUEST['name_w'] ?>(true, event.newMetricName, event.newTargetTitle, event.newHeaderAndBorderColor, event.newHeaderFontColor, false, null, null, /*null,*/ null, null);
            }
        });
		
        $(document).off('resizeHighchart_' + widgetName);
        $(document).on('resizeHighchart_' + widgetName, function(event) 
        {
            showHeader = event.showHeader;
            SnapChart.resize('#<?= $_REQUEST['name_w'] ?>_chartContainer'); // patches-echarts: was .highcharts().reflow()
        });
        
        //Nuova versione
        $.ajax({
            url: "../controllers/getWidgetParams.php",
            type: "GET",
            data: {
                widgetName: "<?= $_REQUEST['name_w'] ?>"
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
                chartColor = widgetData.params.chartColor;
                dataLabelsFontSize = widgetData.params.dataLabelsFontSize; 
                dataLabelsFontColor = widgetData.params.dataLabelsFontColor; 
                chartLabelsFontSize = widgetData.params.chartLabelsFontSize; 
                chartLabelsFontColor = widgetData.params.chartLabelsFontColor;
                appId = widgetData.params.appId;
                flowId = widgetData.params.flowId;
                nrMetricType = widgetData.params.nrMetricType;
                serviceUri = widgetData.params.serviceUri;
                idMetric = widgetData.params.id_metric;
                code = getWidgetCode(widgetData.params.code);
                connections = widgetData.params.connections;

                if (nrMetricType != null) {
                    openWs();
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
                    widgetHeaderColor = "<?= escapeForJS($_REQUEST['frame_color_w']) ?>";
                    widgetHeaderFontColor = "<?= escapeForJS($_REQUEST['headerFontColor']) ?>";
                    rowParameters = widgetData.params.rowParameters;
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

                $('#<?= $_REQUEST['name_w'] ?>_div').parents('li.gs_w').off('resizeWidgets');
                $('#<?= $_REQUEST['name_w'] ?>_div').parents('li.gs_w').on('resizeWidgets', resizeWidget);

                if(firstLoad === false)
                {
                    showWidgetContent(widgetName);
                }
                else
                {
                    setupLoadingPanel(widgetName, widgetContentColor, firstLoad);
                }

                if((widgetData.params.styleParameters !== "")&&(widgetData.params.styleParameters !== "null"))
                {
                    styleParameters = JSON.parse(widgetData.params.styleParameters);
                    groupByAttr = styleParameters['groupByAttr'];
                }

                ////////////lettura code
                if (styleParameters.enableCKEditor && styleParameters.enableCKEditor == "ckeditor" && code != null && code != "null") {
                    var text_ck_area = document.createElement("text_ck_area");
                    text_ck_area.innerHTML = code;
                    var newInfoDecoded = text_ck_area.innerText;
                    newInfoDecoded = newInfoDecoded.replaceAll("function execute()","function execute_" + "<?= $_REQUEST['name_w'] ?>(param)");

                    var elem = document.createElement('script');
                    elem.type = 'text/javascript';
                    elem.innerHTML = newInfoDecoded;
                    try {
                        $('#<?= $_REQUEST['name_w'] ?>_code').append(elem);

                        $('#<?= $_REQUEST['name_w'] ?>_code').css("display", "none");
                    } catch(e) {
                        console.log("Error in appending JS function to DOM on " + widgetName);
                    }
                    //

                    //
                }

                if(widgetData.params.parameters !== null)
                {
                    if(widgetData.params.parameters.length > 0)
                    {
                        widgetParameters = JSON.parse(widgetData.params.parameters);
                        thresholdsJson = widgetParameters;
                    }
                }
                    
                if((widgetData.params.infoJson !== 'null')&&(widgetData.params.infoJson !== ''))
                {
                    infoJson = JSON.parse(widgetData.params.infoJson);
                    //Patch per il resize, non mostriamo i pulsanti info per ora
                    infoJson = null;
                }

                chartType = styleParameters.chartType;
                sortSeriesStr = styleParameters.sortBarValuesM;

                switch(styleParameters.dataLabelsRotation)
                {
                    case 'horizontal':
                        dataLabelsRotation = 0;
                        break;

                    case 'verticalAsc':
                        dataLabelsRotation = 270;
                        break;

                    case 'verticalDesc':
                        dataLabelsRotation = 90;
                        break;

                    default:
                        dataLabelsRotation = 0;
                        break;
                }

                switch(chartType)
                {
                    case 'horizontal':
                        stackingOption = null;
                        highchartsChartType = 'bar';
                        dataLabelsAlign = 'center';
                        dataLabelsVerticalAlign = 'middle';
                        dataLabelsY = 0;
                        break;

                    case 'vertical':
                        stackingOption = null;
                        highchartsChartType = 'column';
                        dataLabelsAlign = 'center';
                        dataLabelsVerticalAlign = 'middle';
                        dataLabelsY = 0;
                        break;

                    case 'horizontalStacked':
                        stackingOption = 'normal';
                        highchartsChartType = 'bar';
                        dataLabelsAlign = 'center';
                        dataLabelsVerticalAlign = 'middle';
                        dataLabelsY = 0;
                        break;

                    case 'verticalStacked':
                        stackingOption = 'normal';
                        highchartsChartType = 'column';
                        dataLabelsAlign = 'center';
                        dataLabelsVerticalAlign = 'middle';
                        dataLabelsY = + 6;
                        break;     

                    default:
                        stackingOption = null;    
                        highchartsChartType = 'bar';
                        dataLabelsAlign = 'center';
                        break;
                }

                if (rowParameters) {
                    rowParameters = JSON.parse(rowParameters);
                }
				//
				if (styleParameters.calendarM){
					if (styleParameters.calendarM == 'yes'){
					$('#<?= $_REQUEST['name_w'] ?>_datetimepicker_cotainer').show();
					}else{
						$('#<?= $_REQUEST['name_w'] ?>_datetimepicker_cotainer').hide();
					}		
				}else{
					$('#<?= $_REQUEST['name_w'] ?>_datetimepicker_cotainer').hide();					
				}
				//
                var key = getQueryString()["entityId"];
                if (key == null) {
                    populateWidget();
                } else {
                    populateWidget(null, null, (styleParameters != null && styleParameters.showContentLoadM != null) ? styleParameters.showContentLoadM : null);
                }


            },
            error: function(errorData)
            {
                console.log("Error in widget params retrieval");
                console.log(JSON.stringify(errorData));
                showWidgetContent(widgetName);
                $("#<?= $_REQUEST['name_w'] ?>_chartContainer").hide();
                $("#<?= $_REQUEST['name_w'] ?>_table").hide(); 
                $('#<?= $_REQUEST['name_w'] ?>_noDataAlert').show();
            }
        });


        //Web socket
        openWs = function(e)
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

                webSocket.addEventListener('open', openWsConn);
                webSocket.addEventListener('close', wsClosed);

                setTimeout(function(){
                    webSocket.removeEventListener('close', wsClosed);
                    webSocket.removeEventListener('open', openWsConn);
                    webSocket.removeEventListener('message', manageIncomingWsMsg);
                    webSocket.close();
                    webSocket = null;
                }, (timeToReload - 2)*1000);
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
                        //    <?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>(firstLoad, metricNameFromDriver, widgetTitleFromDriver, widgetHeaderColorFromDriver, widgetHeaderFontColorFromDriver, fromGisExternalContent, fromGisExternalContentServiceUri, fromGisExternalContentField, fromGisExternalContentRange, fromGisMarker, fromGisMapRef, fromGisFakeId);

                        var newValue = msgObj.newValue;
                        // var point = $('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartContainer').highcharts().series[0].points[0];
                        //    point.update(newValue);

                        rowParameters = newValue;
                        populateWidget();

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
            webSocket.removeEventListener('close', wsClosed);
            webSocket.removeEventListener('open', openWsConn);
            webSocket.removeEventListener('message', manageIncomingWsMsg);
            webSocket = null;
            if(wsRetryActive === 'yes')
            {
                setTimeout(openWs, parseInt(wsRetryTime*1000));
            }
        };

        //Per ora non usata
        wsError = function(e)
        {

        };


        $("#<?= $_REQUEST['name_w'] ?>").on('customResizeEvent', function(event){
            resizeWidget();
        });	
        
        $("#<?= $_REQUEST['name_w'] ?>").off('updateFrequency');
        $("#<?= $_REQUEST['name_w'] ?>").on('updateFrequency', function(event){
            clearInterval(countdownRef);
            timeToReload = event.newTimeToReload;
            countdownRef = startCountdown(widgetName, timeToReload, <?= $_REQUEST['name_w'] ?>, metricNameFromDriver, widgetTitleFromDriver, widgetHeaderColorFromDriver, widgetHeaderFontColorFromDriver, fromGisExternalContent, fromGisExternalContentServiceUri, fromGisExternalContentField, fromGisExternalContentRange, /*randomSingleGeoJsonIndex,*/ fromGisMarker, fromGisMapRef);
        });
        
        countdownRef = startCountdown(widgetName, timeToReload, <?= $_REQUEST['name_w'] ?>, metricNameFromDriver, widgetTitleFromDriver, widgetHeaderColorFromDriver, widgetHeaderFontColorFromDriver, fromGisExternalContent, fromGisExternalContentServiceUri, fromGisExternalContentField, fromGisExternalContentRange, /*randomSingleGeoJsonIndex,*/ fromGisMarker, fromGisMapRef);
        //Fine del codice core del widget
		function clear(){
                dateChoice = null;
                $('#<?= $_REQUEST['name_w'] ?>_datetimepicker').val='';
            }

            seriesCalendar.on('dp.change', function (event) {
                // Reopening the picker can reparse its input without the hidden seconds.
                if (event.date && event.oldDate && event.date.isSame(event.oldDate, 'minute')) {
                    return;
                }
                var date = event.date || null;
                dateChoice = date;
                timeNavCount = 0;
                populateWidget(null, date);
                set_time(date);
            });
            seriesCalendar.data('DateTimePicker').clear();

                if (<?= $_REQUEST['name_w'] ?>_loaded==false){

                document.getElementById('<?= $_REQUEST['name_w'] ?>_droptitle').addEventListener('click', function (e) {
                  const dropdown = e.currentTarget.parentNode;
                  const menu = dropdown.querySelector('.menu');

                  toggleClass(menu,'hide');
               });

                document.getElementById('<?= $_REQUEST['name_w'] ?>_droptitle').addEventListener('change', function (e) {
                    <?= $_REQUEST['name_w'] ?>_select = e.target.textContent.trimEnd();
                    //populateWidget(true, timeRange, "minus", timeNavCount);
                    //loadHyperCube();
                    //drawDiagram(true, xAxisFormat, yAxisType);
                });
                <?= $_REQUEST['name_w'] ?>_loaded = true;
            }

        ///////////////////
        function set_time(timestamp){ 
            ////
            try {
                    execute_<?= $_REQUEST['name_w'] ?>(timestamp); 
                } catch(e) {
                        console.log("Error in JS function time selection"); 
                }
           }
        ///////////////////////////
    });
</script>

<div class="widget" id="<?= $_REQUEST['name_w'] ?>_div">
    <div class='ui-widget-content'>
	    <?php include '../widgets/widgetHeader.php'; ?>
	    <?php include '../widgets/widgetCtxMenu.php'; ?>
        
        <div style="position: relative;">
            <div id="<?= $_REQUEST['name_w'] ?>_loading" class="loadingDiv series-loading-overlay" style="position: absolute; top: 0; left: 0; z-index: 1;">
                <div class="loadingTextDiv">
                    <p>Loading data, please wait</p>
                </div>
                <div class ="loadingIconDiv">
                    <i class='fa fa-spinner fa-spin'></i>
                </div>
            </div>

            <div id="<?= $_REQUEST['name_w'] ?>_content" class="content">
                <?php include '../widgets/commonModules/widgetDimControls.php'; ?>
                <p id="<?= $_REQUEST['name_w'] ?>_noDataAlert" style='text-align: center; font-size: 18px; display:none'>No Data Available</p>
                <div id="<?= $_REQUEST['name_w'] ?>_chartContainer" class="chartContainer"></div>
            </div>
        </div>
		<!-- -->
		<div style="position: relative;">
		 <div class="widget-dropbdown" style="position: absolute;">
                                <div class='dropdown' style="float: left;width: 20%; padding-left: 5%">
                            
                            <div id='<?= $_REQUEST['name_w'] ?>_droptitle' class='dropdown-title title pointerCursor'></div>
                            
                            <div id='<?= $_REQUEST['name_w'] ?>_options' class='menu pointerCursor hide'></div>

                        </div>
                                <div id='<?= $_REQUEST['name_w'] ?>_datetimepicker_cotainer' class ="form-group" style="float: left;width:30%;" hidden>  
                                <div class ='input-group date series-calendar' id='<?= $_REQUEST['name_w'] ?>_datetimepicker' data-date-container='#<?= $_REQUEST['name_w'] ?>_datetimepicker_cotainer' >
                                  <input type ='text' class="form-control" />
                                  <span class ="input-group-addon">
                                    <span class ="glyphicon glyphicon-calendar"></span>
                                  </span>
                                </div>
                              </div>
                              
                         <!--
                            <button id='<?= $_REQUEST['name_w'] ?>_cut' style="float: left;width:25%; padding:0.6em 0em;">Toggle Time Slice</button>
                            <button id='<?= $_REQUEST['name_w'] ?>_stream' style="float: left;width:25%; padding:0.6em 0em;">Toggle Stream Graph</button>
							-->
                 </div>
			</div>
		<!-- -->
    </div>
	<div id="<?= $_REQUEST['name_w'] ?>_code"></div>
</div>
<?php
} catch (\mysqli_sql_exception $widgetDatabaseError) {
    dashboardWidgetDatabaseFailure($widgetDatabaseError,isset($link)?$link:(isset($esbLink)?$esbLink:null),$widgetDatabaseGuard,'html');
} catch (\DashboardWidgetIconDirectoryException $widgetDirectoryError) {
    dashboardWidgetDatabaseHttpFailure($widgetDatabaseGuard,503,'icon_directory_unavailable','Widget icon directory is unavailable.');
} catch (\PDOException $widgetPdoError) {
    error_log('Widget PostgreSQL operation failed at '.basename($widgetPdoError->getFile()).':'.$widgetPdoError->getLine());
    dashboardWidgetDatabaseHttpFailure($widgetDatabaseGuard,500,'database_error','PostgreSQL database operation failed.');
} finally {
    dashboardWidgetDatabaseEnd($widgetDatabaseGuard);
}
?>
