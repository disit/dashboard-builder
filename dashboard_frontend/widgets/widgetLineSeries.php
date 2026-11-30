<?php
/* Dashboard Builder.
   Copyright (C) 2018 DISIT Lab https://www.disit.org - University of Florence

   This program is free software; you can redistribute it and/or
   modify it under the terms of the GNU General Public License
   as published by the Free Software Foundation; either version 2
   of the License, or (at your option) any later version.
   This program is distributed in the hope that it will be useful,
   but WITHOUT ANY WARRANTY; without even the implied warranty of
   MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
   GNU General Public License for more details.
   You should have received a copy of the GNU General Public License
   along with this program; if not, write to the Free Software
   Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA. */
   include('../config.php');
   header("Cache-Control: private, max-age=$cacheControlMaxAge");
?>

<script type='text/javascript'>
    $(document).ready(function <?= $_REQUEST['name_w'] ?>(firstLoad, metricNameFromDriver, widgetTitleFromDriver, widgetHeaderColorFromDriver, widgetHeaderFontColorFromDriver, fromGisExternalContent, fromGisExternalContentServiceUri, fromGisExternalContentField, fromGisExternalContentRange, /*randomSingleGeoJsonIndex,*/ fromGisMarker, fromGisMapRef)
    {
        <?php
            $link = mysqli_connect($host, $username, $password);
            if (checkWidgetNameInDashboard($link, $_REQUEST['name_w'], $_REQUEST['id_dashboard']) === false) {
                eventLog("Returned the following ERROR in widgetLineSeries.php for the widget ".escapeForHTML($_REQUEST['name_w'])." is not instantiated or allowed in this dashboard.");
                exit();
            }
        ?>  
        var hostFile = "<?= escapeForJS($_REQUEST['hostFile']) ?>";
        var widgetName = "<?= $_REQUEST['name_w'] ?>";
        var divContainer = $("#<?= $_REQUEST['name_w'] ?>_content");
        var widgetContentColor = "<?= escapeForJS($_REQUEST['color_w']) ?>";
        var widgetHeaderColor = "<?= escapeForJS($_REQUEST['frame_color_w']) ?>";
        var widgetHeaderFontColor = "<?= escapeForJS($_REQUEST['headerFontColor']) ?>";
        var nome_wid = "<?= $_REQUEST['name_w'] ?>_div";
        var linkElement = $('#<?= $_REQUEST['name_w'] ?>_link_w');
        var color = '<?= escapeForJS($_REQUEST['color_w']) ?>';
        var fontSize = "<?= escapeForJS($_REQUEST['fontSize']) ?>";
        var fontColor = "<?= escapeForJS($_REQUEST['fontColor']) ?>";
        var timeToReload = <?= sanitizeInt('frequency_w') ?>;
        var metricName = "<?= escapeForJS($_REQUEST['id_metric']) ?>";
        var elToEmpty = $("#<?= $_REQUEST['name_w'] ?>_chartContainer");
        var url = "<?= escapeForJS($_REQUEST['link_w']) ?>";
        var embedWidget = <?= $_REQUEST['embedWidget']=='true'?'true':'false' ?>;
        var embedWidgetPolicy = '<?= escapeForJS($_REQUEST['embedWidgetPolicy']) ?>';	
        var headerHeight = 25;
        var showTitle = "<?= escapeForJS($_REQUEST['showTitle']) ?>";
		var hasTimer = "<?= escapeForJS($_REQUEST['hasTimer']) ?>";
		var showHeader = null;
        var widgetProperties, metricData, metricType, series, styleParameters, legendHeight, chartType, highchartsChartType, dataLabelsRotation, 
            dataLabelsAlign, dataLabelsVerticalAlign, dataLabelsY, legendItemClickValue, stackingOption, widgetHeight, 
            xAxisDataset, lineWidth, xAxisTitle, metricName, widgetTitle, countdownRef, widgetParameters, thresholdsJson, infoJson, thresholdObject = null;
        // --- patches-echarts (Phase 2): chart library. Widget choice = styleParameters.chartLibrary, else the platform default.
        var chartLibraryDefault = "<?= (isset($chartLibraryDefault) && $chartLibraryDefault === 'echarts') ? 'echarts' : 'highcharts' ?>";
        // --- end patches-echarts ---
        
        if(((embedWidget === true)&&(embedWidgetPolicy === 'auto'))||((embedWidget === true)&&(embedWidgetPolicy === 'manual')&&(showTitle === "no"))||((embedWidget === false)&&(showTitle === "no")))
	{
		showHeader = false;
	}
	else
	{
		showHeader = true;
	}
        
        //Definizioni di funzione specifiche del widget
        
        //Funzione di calcolo ed applicazione dell'altezza della tabella
        function setTableHeight()
        {
            var height = parseInt($("#<?= $_REQUEST['name_w'] ?>_div").prop("offsetHeight") - 25);
            $("#<?= $_REQUEST['name_w'] ?>_chartContainer").css("height", height);
        }
        
        
        /*Restituisce il JSON delle soglie se presente, altrimenti NULL*/
        /*function getThresholdsJson()
        {
            var thresholdsJson = jQuery.parseJSON(widgetProperties.param.parameters);
            return thresholdsJson;
        }*/
        
        /*Restituisce il JSON delle info se presente, altrimenti NULL*/
        /*function getInfoJson()
        {
            var infoJson = jQuery.parseJSON(widgetProperties.param.infoJson);
            return infoJson;
        }*/
        
        function showModalFieldsInfoFirstAxis()
        {
            var label = $(this).attr("data-label");
            var id = label.replace(/\s/g, '_');
            var info = null;
            
            if(styleParameters.xAxisDataset === series.firstAxis.desc)
            {
                //Grafico non trasposto
                info = infoJson.firstAxis[id];
            }
            else
            {
                //Grafico trasposto
                info = infoJson.secondAxis[id];
            }
            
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
            var info = null;
            
            if(styleParameters.xAxisDataset === series.firstAxis.desc)
            {
                //Grafico non trasposto
                info = infoJson.secondAxis[id];
            }
            else
            {
                //Grafico trasposto
                info = infoJson.firstAxis[id];
            }

            $('#modalWidgetFieldsInfoTitle').html("Detailed info for field <b>" + label + "</b>");
            $('#modalWidgetFieldsInfoContent').html(info);

            $('#modalWidgetFieldsInfo').css({
                'vertical-align': 'middle',
                'position': 'absolute',
                'top': '10%'
            });
            $('#modalWidgetFieldsInfo').modal('show');
        }
        
        
        function labelsFormat()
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
                    format = this.series.name + ': ' + this.y;
                    break;
                    
                default:
                    format = this.y;
                    break;    
            }
            
            //test = '<div style="background-color: red">' + format + '</div>';
            //return test;
            return format;
        }
        
        function getChartSeriesObject(series)
        {
            var chartSeriesObject, singleObject, seriesName, seriesValue, seriesValues, zonesObject, zonesArray, inf, sup, i = null;
            
            if(series !== null)
            {
                chartSeriesObject = [];
                
                var seriesArray = null;
                
                if(styleParameters.xAxisDataset === series.firstAxis.desc)
                {
                    for (var i in series.secondAxis.series) 
                    {
                        seriesName = series.secondAxis.labels[i];
                        seriesValues = series.secondAxis.series[i];

                        if((styleParameters.barsColorsSelect === 'manual')&&((metricNameFromDriver === "undefined")||(metricNameFromDriver === undefined)||(metricNameFromDriver === "null")||(metricNameFromDriver === null)))
                        {
                            singleObject = {
                                name: seriesName,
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
                else
                {
                    for (i = 0; i < series.firstAxis.labels.length; i++) 
                    {
                        seriesName = series.firstAxis.labels[i];
                        seriesArray = [];
                        zonesArray = [];

                        for (var j in series.secondAxis.series) 
                        {
                            seriesArray[j] = series.secondAxis.series[j][i];
                        }
                        
                        if((styleParameters.barsColorsSelect === 'manual')&&((metricNameFromDriver === "undefined")||(metricNameFromDriver === undefined)||(metricNameFromDriver === "null")||(metricNameFromDriver === null)))
                        {
                            singleObject = {
                                name: seriesName,
                                data: seriesArray,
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
                                data: seriesArray,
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
            }
            return chartSeriesObject;
        }
        
        //Metodo di aggiunta dei tasti info, di disegno delle soglie e di completamento dei dropdown delle legende
        function onDraw()
        {
            var dropDownElement, infoIcon, l, trasposto = null;
            //Gestori della pressione del pulsante info per i campi    
            $('#<?= $_REQUEST['name_w'] ?>_chartContainer i.fa-info-circle[data-axis=x]').on("click", showModalFieldsInfoFirstAxis);
            
            //Append degli elementi info alle label della legenda
            
            if(infoJson !== null)
            {
                var count = 0;
                $('#<?= $_REQUEST['name_w'] ?>_chartContainer').find('div.highcharts-legend .highcharts-legend-item span').each(function() 
                {
                    label = $(this).html();
                    id = label.replace(/\s/g, '_');
                    
                    if(styleParameters.xAxisDataset === series.firstAxis.desc)
                    {
                        //Grafico non trasposto
                        singleInfo = infoJson.secondAxis[id];
                        trasposto = false;
                    }
                    else
                    {
                        //Grafico trasposto
                        singleInfo = infoJson.firstAxis[id];
                        trasposto = true;
                    }

                    //if(singleInfo !== '')
                    if((singleInfo !== '')&&((metricNameFromDriver === "undefined")||(metricNameFromDriver === undefined)||(metricNameFromDriver === "null")||(metricNameFromDriver === null)))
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
            
            $('#<?= $_REQUEST['name_w'] ?>_chartContainer i.fa-info-circle[data-axis=y]').on("click", showModalFieldsInfoSecondAxis);
            
            
            //Disegno delle soglie
            var ticks = this.yAxis[0].ticks;   
            var yVal, yValOld, yPix, yPixOld, tick, i, x0, x1, l, halfL, labelL, halfLabelL, labelX, labelY, labelText, labelObj, margin, rectH = null; 

            var tickPositions = this.xAxis[0].tickPositions;

            x0 = this.xAxis[0].toPixels(this.xAxis[0].tickPositions[0]);
            x1 = this.xAxis[0].toPixels(this.xAxis[0].tickPositions[1]);
            l = Math.abs(x1 - x0);

            for (var i = 0; i < tickPositions.length; i++)
            {
                if(i < tickPositions.length - 1)
                {
                    x0 = this.xAxis[0].toPixels(tickPositions[parseInt(i)]);
                    x1 = this.xAxis[0].toPixels(tickPositions[parseInt(i+1)]);
                }
                else
                {
                    x0 = this.xAxis[0].toPixels(tickPositions[parseInt(i)]);
                    x1 = x0 + l;
                }

                x0 = x0 - l/2;
                x1 = x1 - l/2;

                if((thresholdsJson !== null)&&(thresholdsJson !== undefined)&&(thresholdsJson !== 'undefined')&&((metricNameFromDriver === "undefined")||(metricNameFromDriver === undefined)||(metricNameFromDriver === "null")||(metricNameFromDriver === null)))
                {
                    if(thresholdsJson.thresholdObject.firstAxis.desc === styleParameters.xAxisDataset)
                    {
                        thresholdObject = thresholdsJson.thresholdObject.firstAxis.fields[i].thrSeries;
                    }
                    else
                    {
                        thresholdObject = thresholdsJson.thresholdObject.secondAxis.fields[i].thrSeries;
                    }
                    
                    if(thresholdObject.length > 0)
                    {
                        for(var j = 0; j < thresholdObject.length; j++)
                        {
                            switch(styleParameters.alrLook)
                            {
                                case "none":
                                    break;

                                case "lines":
                                    yVal = thresholdObject[j].max;
                                    yPix = this.yAxis[0].toPixels(yVal);

                                    this.renderer.path(['M',x0,yPix,'L',x1,yPix])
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

                                    labelY = yPix + 12;
                                    labelX = x0;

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
                                        zIndex: 4,
                                        rotation: 0
                                    }).add();

                                    break;

                                case "areas":
                                    yValOld = thresholdObject[j].min;
                                    yVal = thresholdObject[j].max;
                                    yPix = this.yAxis[0].toPixels(yVal);
                                    yPixOld = this.yAxis[0].toPixels(yValOld);
                                    rectH = Math.abs(yPix - yPixOld);
                                    var tcolor = new tinycolor (thresholdObject[j].color);
                                    var rgbColor = tcolor.toRgbString();
                                    var hslColor = tcolor.toHsl();
                                    hslColor.l = hslColor.l + 0.3;
                                    var hslString = "hsl(" + hslColor.h + ", " + hslColor.s*100 + "%, " + hslColor.l*100 + "%)";

                                    this.renderer.rect(x0,yPix, l, rectH, 0)
                                    .attr({
                                        'stroke-width': 0,
                                        stroke: hslString,
                                        fill: hslString,
                                        zIndex: 0
                                    })
                                    .add();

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

                                    labelY = yPix + 14;
                                    labelX = x0;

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
                                        zIndex: 4,
                                        rotation: 0
                                    }).add();
                                    break;

                                default:
                                    break;    
                            }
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
            
            var index = 0;
            var distanceFromTop, distanceFromBottom, legendHeight, dropClass, axis = null;
            var wHeight = $("#<?= $_REQUEST['name_w'] ?>_div").height();
            
            //Applicazione dei menu a comparsa sulle labels che hanno già ricevuto il caret (freccia) dall'esecuzione del metodo getXAxisCategories
            if((thresholdsJson !== null)&&(thresholdsJson !== undefined)&&(thresholdsJson !== 'undefined')&&((metricNameFromDriver === "undefined")||(metricNameFromDriver === undefined)||(metricNameFromDriver === "null")||(metricNameFromDriver === null)))
            {
                if(trasposto === false)
                {
                    axis = thresholdsJson.thresholdObject.firstAxis;
                }
                else
                {
                    axis = thresholdsJson.thresholdObject.secondAxis;
                }
        
                //thresholdsJson.thresholdObject.firstAxis.fields.forEach(function(field)
                axis.fields.forEach(function(field)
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
                        //$("div.thrLegend").eq(index).find("ul").append(dropDownElement);
                    });

                    //Su questo widget il menu lo facciamo comparire sempre verso l'alto
                    dropClass = 'dropup';
                    $("#<?= $_REQUEST['name_w'] ?>_chartContainer div.highcharts-xaxis-labels span[opacity='1']").eq(index).find("div.thrLegend").addClass(dropClass);
                    //$("div.thrLegend").eq(index).addClass(dropClass);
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
            
            if((thresholdsJson !== null)&&(thresholdsJson !== undefined)&&(thresholdsJson !== 'undefined'))
            {
                var thresholdObject = thresholdsJson.thresholdObject;                
            }
            
            if(series !== null)
            {
                //Non trasposto
                if(styleParameters.xAxisDataset === series.firstAxis.desc)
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
                else//Trasposto
                {
                    for(var i = 0; i < series.secondAxis.labels.length; i++)
                    {
                        if(infoJson !== null)
                        {
                            label = series.secondAxis.labels[i];
                            id = label.replace(/\s/g, '_');

                            singleInfo = infoJson.secondAxis[id];

                            //Aggiunta pulsante info
                            //if(singleInfo !== '')
                            if((singleInfo !== '')&&((metricNameFromDriver === "undefined")||(metricNameFromDriver === undefined)||(metricNameFromDriver === "null")||(metricNameFromDriver === null)))
                            {
                                //Aggiunta legenda sulle soglie
                                if((metricNameFromDriver === "undefined")||(metricNameFromDriver === undefined)||(metricNameFromDriver === "null")||(metricNameFromDriver === null))
                                {
                                    if((thresholdsJson !== null)&&(thresholdsJson !== undefined)&&(thresholdsJson !== 'undefined'))
                                    {
                                        if(thresholdsJson.thresholdObject.secondAxis.fields[i].thrSeries.length > 0)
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
                                        if(thresholdsJson.thresholdObject.secondAxis.fields[i].thrSeries.length > 0)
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
            }
            return finalLabels;
        }
        
        // --- patches-echarts (Phase 2): Highcharts or ECharts, chosen per widget ---
        // Tooltip point formatter, shared by Highcharts and ECharts (unchanged code).
        var linePointFormatter = function()
                                {
                                    var field = this.series.name;
                                    var desc, min, max, color, label, index, target, message, valueSource = null;
                                    var rangeOnThisField = false;

                                    if((thresholdsJson !== null)&&(thresholdsJson !== undefined)&&(thresholdsJson !== 'undefined'))
                                    {
                                        if(thresholdsJson.thresholdObject.firstAxis.desc === styleParameters.xAxisDataset)
                                        {
                                            target = thresholdsJson.thresholdObject.firstAxis;
                                            valueSource = this.y;
                                        }
                                        else
                                        {
                                            target = thresholdsJson.thresholdObject.secondAxis;
                                            valueSource = this.y;
                                        }

                                        if(target.fields.length > 0)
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

                                            for(var i in target.fields)
                                            {
                                                if(label === target.fields[i].fieldName)
                                                {
                                                    if(target.fields[i].thrSeries.length > 0) 
                                                    {
                                                        for(var j in target.fields[i].thrSeries)
                                                        {
                                                            //if((parseFloat(this.y) >= target.fields[i].thrSeries[j].min)&&(parseFloat(this.y) < target.fields[i].thrSeries[j].max))
                                                            if((parseFloat(valueSource) >= target.fields[i].thrSeries[j].min)&&(parseFloat(valueSource) < target.fields[i].thrSeries[j].max))
                                                            {
                                                                desc = target.fields[i].thrSeries[j].desc;
                                                                min = target.fields[i].thrSeries[j].min;
                                                                max = target.fields[i].thrSeries[j].max;
                                                                color = target.fields[i].thrSeries[j].color;
                                                                rangeOnThisField = true;
                                                            }
                                                        }
                                                    }
                                                    else
                                                    {
                                                        message = "This value doesn't belong to any of the defined ranges";
                                                    }
                                                }
                                            }
                                        }
                                        else
                                        {
                                            rangeOnThisField = false;
                                            message = "This value doesn't belong to any of the defined ranges";
                                        }
                                    }
                                    else
                                    {
                                        rangeOnThisField = false;
                                        message = "This value doesn't belong to any of the defined ranges";
                                    }


                                    if(rangeOnThisField)
                                    {
                                        if((desc !== null)&&(desc !== ''))
                                        {
                                            return '<span style="color:' + this.color + '">\u25CF</span><b> ' + this.series.name + '</b>: <b>' + this.y + '</b><br/>' + 
                                                   '<span style="color:' + this.color + '">\u25CF</span> ' + 'Range: between <b>' + min + '</b> and <b>' + max + '</b><br/>' +
                                                   '<span style="color:' + this.color + '">\u25CF</span> ' + 'Classification: <b>' + desc + '</b>';   
                                        }
                                        else
                                        {
                                            return '<span style="color:' + this.color + '">\u25CF</span><b> ' + this.series.name + '</b>: <b>' + this.y + '</b><br/>' + 
                                                   '<span style="color:' + this.color + '">\u25CF</span> ' + 'Range: between <b>' + min + '</b> and <b>' + max + '</b><br/>';
                                        }
                                    }
                                    else
                                    {
                                        return '<span style="color:' + this.color + '">\u25CF</span><b> ' + this.series.name + '</b>: <b>' + this.y + '</b><br/>' +
                                               '<span style="color:' + this.color + '">\u25CF</span> ' + message + '<br/>';
                                    }
                                };

        function lineChartLibrary() {
            return SnapChart.resolveLibrary(styleParameters ? styleParameters.chartLibrary : null, chartLibraryDefault, true);
        }

        function lineStripHtml(s) {
            return String(s === null || s === undefined ? '' : s).replace(/<[^>]*>/g, '').replace(/&nbsp;/g, ' ').trim();
        }

        // Context like Highcharts' "this" in a point formatter, so the widget's own formatters run unchanged.
        function linePointContext(p, cats) {
            var category = (cats && cats.length) ? cats[p.dataIndex] : p.dataIndex;  // no categories: Highcharts' category is the point index
            return {y: p.value, x: p.dataIndex, category: category, key: category, color: p.color,
                    series: {name: p.seriesName}, point: {y: p.value, category: category, color: p.color}};
        }

        // Thresholds (same data as onDraw): per category band, a dashed line at each range max ("lines")
        // or a light band from min to max ("areas"), with the description (or the max) as label.
        function lineThresholdMarks(nCats) {
            if (!((thresholdsJson !== null) && (thresholdsJson !== undefined) && (thresholdsJson !== 'undefined') && thresholdsJson.thresholdObject &&
                  ((metricNameFromDriver === "undefined") || (metricNameFromDriver === undefined) || (metricNameFromDriver === "null") || (metricNameFromDriver === null)))) {
                return null;
            }
            var look = styleParameters.alrLook;
            if (look !== 'lines' && look !== 'areas') {
                return null;
            }
            var axis = (thresholdsJson.thresholdObject.firstAxis.desc === styleParameters.xAxisDataset)
                ? thresholdsJson.thresholdObject.firstAxis : thresholdsJson.thresholdObject.secondAxis;
            var fields = (axis && axis.fields) ? axis.fields : [];
            var lines = [], areas = [];
            for (var i = 0; i < Math.min(fields.length, nCats); i++) {
                var thr = (fields[i] && fields[i].thrSeries) ? fields[i].thrSeries : [];
                for (var j = 0; j < thr.length; j++) {
                    var max = parseFloat(thr[j].max), min = parseFloat(thr[j].min);
                    var color = thr[j].color || '#ff0000';
                    var text = String(thr[j].desc !== '' && thr[j].desc !== undefined ? thr[j].desc : thr[j].max);
                    var label = {show: true, formatter: text, color: '#000000', backgroundColor: color, padding: [1, 3],
                                 fontFamily: 'Montserrat', fontSize: 10, fontWeight: 'bold', fontStyle: 'italic'};
                    if (look === 'lines' && !isNaN(max)) {
                        lines.push([{coord: [i - 0.5, max], lineStyle: {color: color, type: [6, 3], width: 1},
                                     label: Object.assign({position: 'insideStartBottom'}, label)},
                                    {coord: [i + 0.5, max]}]);
                    } else if (look === 'areas' && !isNaN(max) && !isNaN(min)) {
                        areas.push([{coord: [i - 0.5, min], itemStyle: {color: color, opacity: 0.25},
                                     label: Object.assign({position: 'insideTopLeft'}, label)},
                                    {coord: [i + 0.5, max]}]);
                    }
                }
            }
            return {
                markLine: lines.length ? {silent: true, symbol: 'none', data: lines} : null,
                markArea: areas.length ? {silent: true, data: areas} : null
            };
        }

        // ECharts options built from the same data as Highcharts (chartSeriesObject, xAxisCategories, styleParameters).
        function buildEChartsOptions(seriesObj, cats) {
            var option = SnapChart.echartsBaseOptions({fontFamily: 'Montserrat'});
            cats = cats || [];
            // getXAxisCategories() returns [] when infoJson is null (upstream): Highcharts then labels the axis 0, 1, 2...
            var nPoints = 0;
            for (var c = 0; c < (seriesObj || []).length; c++) {
                nPoints = Math.max(nPoints, ((seriesObj[c] && seriesObj[c].data) || []).length);
            }
            var axisCats = cats.length ? cats : Array.apply(null, Array(nPoints)).map(function (x, i) { return String(i); });
            option.xAxis = {
                type: 'category',
                data: axisCats.slice(),
                name: xAxisTitle || '',
                nameLocation: 'end',
                nameTextStyle: {fontFamily: 'Montserrat', fontWeight: 'bold', fontStyle: 'italic',
                                fontSize: parseFloat(styleParameters.rowsLabelsFontSize) || 12,
                                color: styleParameters.rowsLabelsFontColor || '#666666',
                                align: 'right', verticalAlign: 'top', padding: [27, 0, 0, 0]},
                nameGap: 0,  // F46
                axisTick: {show: false}, axisLine: {lineStyle: {color: '#ccd6eb'}},  // F46
                axisLabel: {
                    margin: 10, fontFamily: 'Montserrat', fontWeight: 'bold',
                    fontSize: parseFloat(styleParameters.rowsLabelsFontSize) || 12,
                    snapKeepFontSize: true, // Highcharts renders these labels as HTML.
                    color: styleParameters.rowsLabelsFontColor || '#666666',
                    formatter: function (value) {
                        return lineStripHtml(value);  // Highcharts labels are HTML (info icons, threshold drop-downs)
                    }
                }
            };
            option.yAxis = {
                type: 'value',
                snapHc: {threshold: (highchartsChartType === 'area' || highchartsChartType === 'column') ? 0 : null,
                         labelFontSize: parseFloat(styleParameters.colsLabelsFontSize) || 11},  // F3: scale like Highcharts
                splitLine: {lineStyle: {color: '#e6e6e6'}},
                axisLabel: {
                    fontFamily: 'Montserrat', fontWeight: 'bold',
                    fontSize: parseFloat(styleParameters.colsLabelsFontSize) || 12,
                    color: styleParameters.colsLabelsFontColor || '#666666'
                }
            };
            option.grid = {left: 10, right: 20, top: 20, bottom: (xAxisTitle ? 60 : 40), containLabel: true,
                           snapHcPlot: true};  // F13: plot height like Highcharts

            var area = (highchartsChartType === 'area');
            var width = parseFloat(lineWidth);
            if (isNaN(width) || area) {
                width = 2;  // plotOptions.line.lineWidth applies to lines only
            }
            var showLabels = styleParameters.dataLabels !== 'no';
            var list = [];
            for (var i = 0; i < (seriesObj || []).length; i++) {
                var s = seriesObj[i];
                var item = {
                    type: 'line',
                    name: s.name,
                    symbol: 'circle',
                    symbolSize: 7,
                    snapHcMarker: {index: i, kind: (highchartsChartType === 'area') ? 'area' : 'line'},  // F4
                    lineStyle: {width: width},
                    emphasis: {disabled: true},  // states.hover.enabled: false
                    data: (s.data || []).map(function (v) {
                        return (v === null || v === undefined || v === '') ? null : Number(v);
                    }),
                    label: {
                        show: showLabels,
                        position: 'inside',  // F46
                        rotate: -(parseFloat(dataLabelsRotation) || 0),
                        fontFamily: 'Montserrat', fontWeight: 'bold', fontStyle: 'italic',
                        fontSize: parseFloat(styleParameters.dataLabelsFontSize) || 11,
                        color: styleParameters.dataLabelsFontColor || '#000000',
                        formatter: function (p) {
                            var out = labelsFormat.call(linePointContext(p, cats));
                            return (out === null || out === undefined) ? '' : String(out);
                        }
                    },
                    snapHcLabelOverlap: true  // F26: Highcharts hideOverlappingLabels (was labelLayout: {hideOverlap: true})
                };
                if (area) {
                    item.z = 2 + i * 0.01;  // F46
                    item.areaStyle = {opacity: 0.75};
                }
                if (stackingOption) {
                    item.stack = 'total';
                    item.stackOrder = 'seriesDesc';  // F46: Highcharts reversedStacks
                }
                if (s.color) {
                    item.itemStyle = {color: s.color};
                    item.lineStyle.color = s.color;
                }
                list.push(item);
            }
            var marks = lineThresholdMarks(axisCats.length);
            if (marks && list.length) {
                if (marks.markLine) { list[0].markLine = marks.markLine; }
                if (marks.markArea) { list[0].markArea = marks.markArea; }
            }
            option.series = list;

            option.tooltip.trigger = 'axis';  // F42
            option.tooltip.snapHcNearest = true;
            option.tooltip.snapHcTip = {gradient: true};  // F41
            option.tooltip.formatter = function (p) {
                p = [].concat(p)[0];  // F42
                if (!p) { return ''; }
                var ctx = linePointContext(p, cats);
                return '<span style="font-size: 10px">' + lineStripHtml(ctx.category) + '</span><br/>' + linePointFormatter.call(ctx);
            };

            option.legend = {
                show: true, bottom: 0, type: 'plain', snapWrap: true, itemGap: 24,
                selectedMode: !(highchartsChartType === 'line'),  // Highcharts: legendItemClick returns false for lines
                textStyle: {fontFamily: 'Montserrat', fontSize: parseFloat(styleParameters.legendFontSize) || 12,
                            snapKeepFontSize: true, // Highcharts uses an HTML legend.
                            color: styleParameters.legendFontColor || '#333333'},
                formatter: function (name) {
                    return lineStripHtml(name);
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
            return option;
        }

        // Dispatcher: drawHighcharts is the original Highcharts code, run only when the widget uses Highcharts.
        function lineDrawChart(seriesObj, cats, drawHighcharts) {
            var lib = lineChartLibrary();
            var containerSel = '#<?= $_REQUEST['name_w'] ?>_chartContainer';
            if (lib === 'echarts') {
                SnapChart.create('echarts', containerSel, buildEChartsOptions(seriesObj, cats));
            } else if (lib === 'highcharts') {
                if (window.echarts && echarts.getInstanceByDom($(containerSel)[0])) {
                    SnapChart.dispose(containerSel);
                }
                drawHighcharts();
            } else {
                SnapChart.showNotAvailable(containerSel);
            }
        }
        // --- end patches-echarts ---

        function resizeWidget()
	{
            setWidgetLayout(hostFile, widgetName, widgetContentColor, widgetHeaderColor, widgetHeaderFontColor, showHeader, headerHeight, hasTimer);
            SnapChart.resize('#<?= $_REQUEST['name_w'] ?>_chartContainer'); // patches-echarts: was .highcharts().reflow()
	}
        //Fine definizioni di funzione  
        
        //Codice core del widget
        if(url === "null")
        {
            url = null;
        }
        
        if((metricNameFromDriver === "undefined")||(metricNameFromDriver === undefined)||(metricNameFromDriver === "null")||(metricNameFromDriver === null))
        {
            metricName = "<?= escapeForJS($_REQUEST['id_metric']) ?>";
            widgetTitle = "<?= sanitizeTitle($_REQUEST['title_w']) ?>";
            widgetHeaderColor = "<?= escapeForJS($_REQUEST['frame_color_w']) ?>";
            widgetHeaderFontColor = "<?= escapeForJS($_REQUEST['headerFontColor']) ?>";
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
        //addLink(widgetName, url, linkElement, divContainer, null);
        
        //Nuova versione
        if(('<?= sanitizeJsonRelaxed2($_REQUEST['styleParameters']) ?>' !== "")&&('<?= sanitizeJsonRelaxed2($_REQUEST['styleParameters']) ?>' !== "null"))
        {
            styleParameters = JSON.parse('<?= sanitizeJsonRelaxed2($_REQUEST['styleParameters']) ?>');
        }
        
        if('<?= sanitizeJsonRelaxed2($_REQUEST['parameters']) ?>'.length > 0)
        {
            widgetParameters = JSON.parse('<?= sanitizeJsonRelaxed2($_REQUEST['parameters']) ?>');
            thresholdsJson = widgetParameters;
        }
        
        if(('<?= sanitizeJsonRelaxed2($_REQUEST['infoJson']) ?>' !== 'null')&&('<?= sanitizeJsonRelaxed2($_REQUEST['infoJson']) ?>' !== ''))
        {
            infoJson = JSON.parse('<?= sanitizeJsonRelaxed2($_REQUEST['infoJson']) ?>');
            infoJson = null;
        }
        
        chartType = styleParameters.chartType;
        lineWidth = styleParameters.lineWidth;
        
        switch(chartType)
        {
            case 'lines':
                stackingOption = null;
                highchartsChartType = 'line';
                dataLabelsAlign = 'center';
                dataLabelsVerticalAlign = 'middle';
                dataLabelsY = 0;
                break;

            case 'area':
                stackingOption = null;
                highchartsChartType = 'area';
                dataLabelsAlign = 'center';
                dataLabelsVerticalAlign = 'middle';
                dataLabelsY = 0;
                break;

            case 'stacked':
                stackingOption = 'normal';
                highchartsChartType = 'area';
                dataLabelsAlign = 'center';
                dataLabelsVerticalAlign = 'middle';
                dataLabelsY = 0;
                break;    

            default:
                stackingOption = null;    
                highchartsChartType = 'line';
                dataLabelsAlign = 'center';
                break;
        }
        
        
        $.ajax({
            url: getMetricDataUrl,
            type: "GET",
            data: {"IdMisura": ["<?= escapeForJS($_REQUEST['id_metric']) ?>"]},
            async: true,
            dataType: 'json',
            success: function (data) 
            {
                metricData = data;
                $("#" + widgetName + "_loading").css("display", "none");
                
                if(metricData.data.length !== 0)
                {
                    metricType = metricData.data[0].commit.author.metricType;
                    series = JSON.parse(metricData.data[0].commit.author.series);

                    widgetHeight = parseInt($("#<?= $_REQUEST['name_w'] ?>_chartContainer").height() + 25);

                    //Disegno del grafico
                    var chartSeriesObject = getChartSeriesObject(series);
                    var legendWidth = $("#<?= $_REQUEST['name_w'] ?>_content").width();
                    var xAxisCategories = getXAxisCategories(series, widgetHeight);

                    //Non trasposto
                    if(styleParameters.xAxisDataset === series.firstAxis.desc)
                    {
                        xAxisTitle = series.firstAxis.desc;
                    }
                    else//Trasposto
                    {
                        xAxisTitle = series.secondAxis.desc;
                    }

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

                    $(function () {
                        // patches-echarts: Highcharts code unchanged, drawn only when the widget uses Highcharts
                        lineDrawChart(chartSeriesObject, xAxisCategories, function () {
                        Highcharts.chart('<?= $_REQUEST['name_w'] ?>_chartContainer', {
                            chart: {
                                type: highchartsChartType,
                                backgroundColor: 'transparent',
                                //Funzione di applicazione delle soglie
                                events: {
                                    load: onDraw
                                }
                            },
                            //Per disabilitare il menu in alto a destra
                            exporting: 
                            { 
                                enabled: false 
                            },
                            //Non cancellare sennò ci mette il titolo di default
                            title: {
                                text: ''
                            },
                            //Non cancellare sennò ci mette il sottotitolo di default
                            subtitle: {
                                text: ''
                            },

                            xAxis: {
                                categories: xAxisCategories,
                                title: {
                                    align: 'high',
                                    offset: 20,
                                    text: xAxisTitle,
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
                                   useHTML: true,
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
                                gridZIndex: 0,
                                title: {
                                    text: null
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
                                pointFormatter: linePointFormatter
                            },
                            plotOptions: {
                                series: {
                                    groupPadding: 0.1,
                                    pointPadding: 0,
                                    stacking: stackingOption,
                                    states: {
                                        hover: {
                                            enabled: false
                                        }
                                    }
                                },
                                line: {
                                    events: {
                                        legendItemClick: function(){ return false;}//Per ora disabilitiamo la funzione show/hide perché interferisce con gli handler dei tasti info
                                    },
                                    lineWidth: lineWidth
                                }
                            },
                            legend: {
                                useHTML: true,
                                labelFormatter: function () {
                                    return this.name;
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
                        });
                        });  // patches-echarts: end of the Highcharts draw function
                    });
                }
                else
                {
                   showWidgetContent(widgetName);
                   $("#<?= $_REQUEST['name_w'] ?>_chartContainer").hide();
                   $("#<?= $_REQUEST['name_w'] ?>_table").hide(); 
                   $('#<?= $_REQUEST['name_w'] ?>_noDataAlert').show();
                }    
            },
            error: function(errorData)
            {
                metricData = null;
                console.log("Error in data retrieval");
                console.log(JSON.stringify(errorData));
                showWidgetContent(widgetName);
                $("#<?= $_REQUEST['name_w'] ?>_chartContainer").hide();
                $("#<?= $_REQUEST['name_w'] ?>_table").hide(); 
                $('#<?= $_REQUEST['name_w'] ?>_noDataAlert').show();
            }
        });
        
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
    });
</script>

<div class="widget" id="<?= $_REQUEST['name_w'] ?>_div">
    <div class='ui-widget-content'>
        <?php include '../widgets/widgetHeader.php'; ?>
        <?php include '../widgets/widgetCtxMenu.php'; ?>
        
        <div id="<?= $_REQUEST['name_w'] ?>_loading" class="loadingDiv">
            <div class="loadingTextDiv">
                <p>Loading data, please wait</p>
            </div>
            <div class ="loadingIconDiv">
                <i class='fa fa-spinner fa-spin'></i>
            </div>
        </div>
        
        <div id="<?= $_REQUEST['name_w'] ?>_content" class="content">
            <?php include '../widgets/commonModules/widgetDimControls.php'; ?>
            <p id="<?= $_REQUEST['name_w'] ?>_noDataAlert" style='text-align: center; font-size: 18px; display:none'>Nessun dato disponibile</p>
            <div id="<?= $_REQUEST['name_w'] ?>_chartContainer" class="chartContainer"></div>
        </div>
    </div>	
</div> 