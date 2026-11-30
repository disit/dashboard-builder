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
                eventLog("Returned the following ERROR in widgetSpeedometer.php for the widget ".escapeForHTML($_REQUEST['name_w'])." is not instantiated or allowed in this dashboard.");
                exit();
            }
        ?> 
        var hostFile = "<?= escapeForJS($_REQUEST['hostFile']) ?>";
        var widgetName = "<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>";
        var wsRetryActive, wsRetryTime, chartRef = null;
        // --- patches-echarts (Phase 2): chart library. Widget choice = styleParameters.chartLibrary, else the platform default.
        var chartLibraryDefault = "<?= (isset($chartLibraryDefault) && $chartLibraryDefault === 'echarts') ? 'echarts' : 'highcharts' ?>";
        // --- end patches-echarts ---
        var widgetProperties, fontSize, chartColor, widgetContentColor, widgetHeaderColor, widgetHeaderFontColor, showTitle, showHeader, hasTimer, thresholdObject, styleParameters, metricType, metricData, pattern, udm,
            widgetParameters, paneObj, minGauge, maxGauge, shownValue, plotOptionsObj, sizeRowsWidget, originalMetricType, alarmSet, dataLabelsFontSize, dataLabelsFontColor, chartLabelsFontSize, chartLabelsFontColor,
            plotBandObj, plotBandSet, hasNegativeValues, metricName, widgetTitle, countdownRef, udmObj, timeToReload, appId, flowId, nrMetricType, idMetric,
            chart, widgetParameters, sm_based, rowParameters, sm_field, webSocket, openWs, manageIncomingWsMsg, openWsConn, wsClosed, dateTime = null;
        var metricName = "<?= escapeForJS($_REQUEST['id_metric']) ?>";
        var elToEmpty = $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartContainer");
        var hasThresholds = false;
        var embedWidget = <?= $_REQUEST['embedWidget']=='true'?'true':'false' ?>;
        var embedWidgetPolicy = '<?= escapeForJS($_REQUEST['embedWidgetPolicy']) ?>';	
        var headerHeight = 25;
        var needWebSocket = false;
        var rowParametersUrl = null;

        console.log("Entrato in widgetSpeedometer --> " + widgetName);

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
                <?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>(true, metricName, "<?= sanitizeTitle($_REQUEST['title_w']) ?>", "<?= escapeForJS($_REQUEST['frame_color_w']) ?>", "<?= escapeForJS($_REQUEST['headerFontColor']) ?>", false, null, null, /*null,*/ null, null, null);
            }
        });
		
	$(document).off('resizeHighchart_' + widgetName);
        $(document).on('resizeHighchart_' + widgetName, function(event) 
        {
            showHeader = event.showHeader;
            SnapChart.resize('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartContainer'); // patches-echarts: was .highcharts().reflow()
        });
        
        //Definizioni di funzione specifiche del widget
        
        function populateWidget()
        {
            if(metricData !== null)
            {
                if(metricData.data[0] !== 'undefined')
                {
                    if(metricData.data.length > 0)
                    {
                        pattern = /Percentuale\//;
                        metricType = metricData.data[0].commit.author.metricType;
                        hasNegativeValues = parseInt(metricData.data[0].commit.author.hasNegativeValues);
                        
                        if(pattern.test(metricType))
                        {
                            minGauge = 0;
                            maxGauge = parseInt(metricType.substring(12));
                            if(metricData.data[0].commit.author.quant_perc1 !== null)
                            {
                                shownValue = parseFloat(parseFloat(metricData.data[0].commit.author.quant_perc1).toFixed(1));
                            }
                        }
                        else
                        {
                            switch(metricType)
                            {
                                case "Intero":
                                    /*if(metricData.data[0].commit.author.value_num !== null)
                                    {
                                       shownValue = parseInt(metricData.data[0].commit.author.value_num);
                                    }
                                    else
                                    {
                                       shownValue = 0;
                                    }
                                    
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
                                    maxGauge = Math.floor(shownValue + (Math.random() * 25) + 10);*/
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
                                    break;

                                case "Float":
                                    /*if(metricData.data[0].commit.author.value_num !== null)
                                    {
                                        shownValue = parseFloat(parseFloat(metricData.data[0].commit.author.value_num).toFixed(1));
                                    }
                                    else
                                    {
                                       shownValue = 0;
                                    }
                                    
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
                                    
                                    maxGauge = Math.floor(shownValue + (Math.random() * 25) + 10);*/
                                    if(metricData.data[0].commit.author.value_num !== null)
                                    {
                                        shownValue = parseFloat(parseFloat(metricData.data[0].commit.author.value_num).toFixed(1));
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
                                    break;

                                case "Percentuale":
                                    minGauge = 0;
                                    maxGauge = 100;
                                    if(metricData.data[0].commit.author.value_perc1 !== null)
                                    {
                                        udm = "%";
                                        shownValue = parseFloat(parseFloat(metricData.data[0].commit.author.value_perc1).toFixed(1));
                                    }
                                    break;

                                default:
                                    break;
                            }
                        }
                        
                        //innerRadius = "96%";
                        //outerRadius = "100%";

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

                        //Controllo tipo metrica non compatibile col widget
                        if((shownValue !== null) && (minGauge !== null) && (maxGauge !== null))
                        {
                           if(hasThresholds)
                           {
                              //Applicazione soglie
                              plotBandSet = [];
                              plotBandObj = null;//Va resettato ad ogni iterazione, per evitare di inserire bande colorate fuori scala e rovinare il widget
                              
                              var op, op1, op2 = null;
                              
                              for(var i = 0; i < thresholdObject.length; i++) 
                              {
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
                                          //innerRadius: innerRadius,
                                          //outerRadius: outerRadius
                                      };
                                    }
                                    else
                                    {
                                       plotBandObj  = {
                                          color: thresholdObject[i].color, 
                                          from: minGauge, 
                                          to: thresholdObject[i].thr1, 
                                          //innerRadius: innerRadius,
                                          //outerRadius: outerRadius
                                      };
                                    }
                                 }
                                 
                                 //Semiretta destra
                                 if(((thresholdObject[i].op === "greater")||(thresholdObject[i].op === "greaterEqual"))&&(parseFloat(thresholdObject[i].thr1) <= maxGauge))
                                 {
                                    if(thresholdObject[i].thr1 <= minGauge)
                                    {
                                       plotBandObj  = {
                                          color: thresholdObject[i].color, 
                                          from: minGauge, 
                                          to: maxGauge, 
                                          //innerRadius: innerRadius,
                                          //outerRadius: outerRadius
                                       };
                                    }
                                    else
                                    {
                                       plotBandObj  = {
                                          color: thresholdObject[i].color, 
                                          from: thresholdObject[i].thr1, 
                                          to: maxGauge, 
                                          //innerRadius: innerRadius,
                                          //outerRadius: outerRadius
                                      };
                                    }
                                 }
                                 
                                 //Uguale a
                                 if((thresholdObject[i].op === "equal")&&(parseFloat(thresholdObject[i].thr1) <= maxGauge)&&(parseFloat(thresholdObject[i].thr1) >= minGauge))
                                 {
                                    var minLine = parseFloat(thresholdObject[i].thr1) - Math.abs(maxGauge - minGauge)*0.0025;
                                    var maxLine = parseFloat(thresholdObject[i].thr1) + Math.abs(maxGauge - minGauge)*0.0025;       

                                    plotBandObj  = {
                                       color: thresholdObject[i].color, 
                                       from: minLine, 
                                       to: maxLine, 
                                       //innerRadius: innerRadius,
                                       //outerRadius: outerRadius
                                    };
                                 }
                                 
                                 //Diverso da
                                 if((thresholdObject[i].op === "notEqual")&&(parseFloat(thresholdObject[i].thr1) <= maxGauge)&&(parseFloat(thresholdObject[i].thr1) >= minGauge))
                                 {
                                    var minLine = parseFloat(thresholdObject[i].thr1) - Math.abs(maxGauge - minGauge)*0.0025;
                                    var maxLine = parseFloat(thresholdObject[i].thr1) + Math.abs(maxGauge - minGauge)*0.0025;       

                                    plotBandObj  = {
                                       color: thresholdObject[i].color, 
                                       from: minLine, 
                                       to: maxLine, 
                                       //innerRadius: innerRadius,
                                       //outerRadius: outerRadius
                                    };                                  
                                 }
                                 
                                 //Intervallo bi-limitato
                                 if(((thresholdObject[i].op === "intervalOpen")||(thresholdObject[i].op === "intervalClosed")||(thresholdObject[i].op === "intervalLeftOpen")||(thresholdObject[i].op === "intervalRightOpen"))&&(!((parseFloat(thresholdObject[i].thr1) <= minGauge)&&(parseFloat(thresholdObject[i].thr2) <= minGauge)))&&(!((parseFloat(thresholdObject[i].thr1) >= maxGauge)&&(parseFloat(thresholdObject[i].thr2) >= maxGauge))))
                                 {
                                    //Sforamento inferiore
                                    if((parseFloat(thresholdObject[i].thr1) <= minGauge)&&(parseFloat(thresholdObject[i].max) < maxGauge))
                                    {
                                       plotBandObj  = {
                                          color: thresholdObject[i].color, 
                                          from: minGauge, 
                                          to: thresholdObject[i].thr2, 
                                          //innerRadius: innerRadius,
                                          //outerRadius: outerRadius
                                      };
                                    }

                                    //Sforamento superiore
                                    if((parseFloat(thresholdObject[i].thr2) >= maxGauge)&&(parseFloat(thresholdObject[i].thr1) >= minGauge))
                                    {
                                       plotBandObj  = {
                                          color: thresholdObject[i].color, 
                                          from: thresholdObject[i].thr1, 
                                          to: maxGauge, 
                                          //innerRadius: innerRadius,
                                          //outerRadius: outerRadius
                                      };
                                    }

                                    //Sforamento da ambo i lati
                                    if((parseFloat(thresholdObject[i].thr2) >= maxGauge)&&(parseFloat(thresholdObject[i].thr1) <= minGauge))
                                    {
                                       plotBandObj  = {
                                          color: thresholdObject[i].color, 
                                          from: minGauge, 
                                          to: maxGauge, 
                                          //innerRadius: innerRadius,
                                          //outerRadius: outerRadius
                                      };
                                    }

                                    //Nessun sforamento
                                    if((parseFloat(thresholdObject[i].thr2) < maxGauge)&&(parseFloat(thresholdObject[i].thr1) > minGauge))
                                    {
                                       plotBandObj  = {
                                          color: thresholdObject[i].color, 
                                          from: thresholdObject[i].thr1, 
                                          to: thresholdObject[i].thr2, 
                                          //innerRadius: innerRadius,
                                          //outerRadius: outerRadius
                                      };
                                    }
                                    //In tutti gli altri casi (cioé con la banda interamente sopra il massimo o interamente sotto il minimo) non disegnamo banda colorata.
                                 }
                                 
                                 if(plotBandObj !== null)
                                 {
                                    plotBandSet.push(plotBandObj);
                                 }
                              }
                           }
                           else
                           {
                              //Nessuna soglia, usiamo un colore di default
                              plotBandSet = [{
                                 from: minGauge,
                                 to: maxGauge,
                                 color: chartColor,
                                 id: "noThrPlotBand"
                              }];
                           }
                           
                           //NON CANCELLARE - Da riusare quando ripristiniamo il blink ad allarme attivo.
                            /*if((threshold === null) || (thresholdEval === null))
                            {
                                //In questo caso non mostriamo soglia d'allarme.
                                threshold = 0;

                                //Per qualsiasi combinazione non prevista impostiamo un unico colore (verde)
                                plotBandSet = [{
                                            from: minGauge,
                                            to: maxGauge,
                                            color: chartColors[0],
                                            thickness: thicknessVal
                                        }];

                                if((limSup1 === null) && (limSup2 === null))
                                {
                                    plotBandSet = [{
                                            from: minGauge,
                                            to: maxGauge,
                                            color: chartColors[0],
                                            thickness: thicknessVal
                                        }];
                                }
                                else
                                {
                                    if(limSup1 !== null)
                                    {
                                        plotBandSet = [
                                        {  
                                            from: minGauge,
                                            to: limSup1,
                                            color: chartColors[0],
                                            thickness: thicknessVal
                                        },
                                        {  
                                            from: limSup1,
                                            to: maxGauge,
                                            color: chartColors[1],
                                            thickness: thicknessVal
                                        }
                                        ];
                                    }
                                    if((limSup1 !== null) && (limSup2 !== null))
                                    {
                                        plotBandSet = [
                                        {  
                                            from: minGauge,
                                            to: limSup1,
                                            color: chartColors[0],
                                            thickness: thicknessVal
                                        },
                                        {  
                                            from: limSup1,
                                            to: limSup2,
                                            color: chartColors[1],
                                            thickness: thicknessVal
                                        },
                                        {  
                                            from: limSup2,
                                            to: maxGauge,
                                            color: chartColors[2],
                                            thickness: thicknessVal
                                        }        
                                        ];
                                    }
                                }
                            }
                            else
                            {
                                //Distinguiamo in base all'operatore di confronto
                                switch(thresholdEval)
                                {
                                    //Allarme attivo se il valore attuale è sotto la soglia
                                    case '<':
                                        if(shownValue < threshold)
                                        {
                                           //Allarme
                                           //alarmSet = true;
                                        }

                                        plotBandSet = [
                                            {
                                                from: minGauge,
                                                to: threshold,
                                                color: chartColors[2],
                                                thickness: thicknessVal
                                            },        
                                            {
                                                from: threshold,
                                                to: maxGauge,
                                                color: chartColors[0],
                                                thickness: thicknessVal
                                            }
                                        ];
                                        break;

                                    //Allarme attivo se il valore attuale è sopra la soglia
                                    case '>':
                                        if(shownValue > threshold)
                                        {
                                           //Allarme
                                           //alarmSet = true;
                                        }

                                        plotBandSet = [
                                            {
                                                from: minGauge,
                                                to: threshold,
                                                color: chartColors[0],
                                                thickness: thicknessVal
                                            }, 
                                            {
                                                from: threshold,
                                                to: maxGauge,
                                                color: chartColors[2],
                                                thickness: thicknessVal
                                            }
                                        ];
                                        break;

                                    //Allarme attivo se il valore attuale è uguale alla soglia (errore sui float = 0.01%)
                                    case '=':
                                        delta = Math.abs(shownValue - threshold);
                                        deltaPerc = ((delta / threshold)*100);

                                        if(deltaPerc <= 0.01)
                                        {
                                            //Allarme
                                            //alarmSet = true;
                                        }

                                        var incAlr = parseInt(threshold*0.05);
                                        var infAlr = threshold-incAlr;
                                        var supAlr = parseInt(threshold) + incAlr;

                                        plotBandSet = [
                                            {
                                                from: minGauge,
                                                to: infAlr,
                                                color: chartColors[0],
                                                thickness: thicknessVal
                                            },
                                            {
                                                from: infAlr,
                                                to: supAlr,
                                                color: chartColors[2],
                                                thickness: thicknessVal
                                            },
                                            {
                                                from: supAlr,
                                                to: maxGauge,
                                                color: chartColors[0],
                                                thickness: thicknessVal
                                            }
                                        ];
                                        break;    

                                    //Non gestiamo altri operatori 
                                    default:
                                        threshold = 0;
                                        plotBandSet = [{
                                            from: minGauge,
                                            to: maxGauge,
                                            color: chartColors[0],
                                            thickness: thicknessVal
                                        }];
                                        break;
                                 }
                            }*/

                                plotOptionsObj = {
                                    gauge : {
                                        dial : {
                                            baseWidth: 2,
                                            topWidth: 1
                                        }
                                    }
                                };

                                paneObj = [{
                                    startAngle: -135,
                                    endAngle: 135,
                                    size: '98%',
                                    center: ['50%', '50%'],
                                    background: [{
                                            backgroundColor: {
                                                linearGradient: {x1: 0, y1: 0, x2: 0, y2: 1},
                                                stops: [
                                                    [0, '#FFF'],
                                                    [1, '#333']
                                                ]
                                            },
                                            borderWidth: 0,
                                            outerRadius: '100%'
                                        }, {
                                            backgroundColor: {
                                                linearGradient: {x1: 0, y1: 0, x2: 0, y2: 1},
                                                stops: [
                                                    [0, '#333'],
                                                    [1, '#FFF']
                                                ]
                                            },
                                            borderWidth: 0,
                                            outerRadius: '100%'
                                        }, {
                                            // default background
                                        }, {
                                            backgroundColor: '#DDD',
                                            borderWidth: 0,
                                            outerRadius: '100%',
                                            innerRadius: '100%'
                                        }]
                                }];

                                dataLabelsObj = {
                                    enabled: true,
                                    style: {
                                        fontWeight: 'bold',
                                        fontSize: '12px',
                                        "text-shadow": "1px 1px 1px rgba(0,0,0,0.20)",
                                        "textOutline": "1px 1px contrast",
                                        fontFamily: 'Verdana'
                                    },
                                    borderWidth: 0,
                                    //y: parseInt($("#" + widgetName + "_div").prop("offsetHeight") - widgetHeaderHeight)*0.4,
                                    format: '<div style="text-align:center"><span>{y}</span>'
                                };

                                yAxisObj = {
                                    min: minGauge,
                                    max: maxGauge,
                                    minorTickInterval: 'auto',
                                    minorTickWidth: 1,
                                    minorTickLength: 4,
                                    minorTickPosition: 'outside',
                                    minorTickColor: '#666',
                                    tickPixelInterval: 30,
                                    tickWidth: 2,
                                    tickPosition: 'outside',
                                    tickLength: 6,
                                    //tickInterval: 2,
                                    tickColor: '#666',
                                    labels: {
                                        step: 2,
                                        //rotation: 'auto',
                                        distance: -20,
                                        style: {
                                            "text-shadow": "1px 1px 1px rgba(0,0,0,0.20)",
                                            "textOutline": "1px 1px contrast",
                                            fontFamily: 'Verdana'
                                        }
                                    },
                                    title: udmObj,
                                    plotBands: plotBandSet 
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
                                speedoDrawChart(function () {
                                chartRef = Highcharts.chart('<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartContainer', {
                                    credits: {
                                        enabled: false
                                    },
                                    chart: {
                                        type: 'gauge',
                                        backgroundColor: 'transparent',
                                        plotBackgroundColor: null,
                                        plotBackgroundImage: null,
                                        plotBorderWidth: 0,
                                        plotShadow: false,
                                        events: {
                                            load: function () {
                                                $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartColorMenuItem").trigger('chartCreated');
                                            }
                                        }
                                    },
                                    //NON RIMUOVERE        
                                    title: {
                                        text: ''
                                    },
                                    pane: paneObj,
                                    plotOptions: plotOptionsObj,
                                    yAxis: yAxisObj,
                                    tooltip: {
                                        useHTML: true,
                                        formatter: function() {
                                            return '<div>Last Date and Time: ' + dateTime + '</div>';
                                        }
                                    },
                                    series: [{
                                        data: [shownValue],
                                        tooltip: {
                                            enabled: false
                                        },
                                        dataLabels: dataLabelsObj
                                    }],
                                    exporting: {
                                        enabled: false
                                    }
                                });
                                });  // patches-echarts: end of the Highcharts draw function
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
        }
        
        // --- patches-echarts (Phase 2): Highcharts or ECharts, chosen per widget ---
        function speedoChartLibrary() {
            return SnapChart.resolveLibrary(styleParameters ? styleParameters.chartLibrary : null, chartLibraryDefault, true);
        }

        // Round tick step (1, 2, 2.5, 5 x 10^n) >= x, like the Highcharts tick interval.
        function speedoNiceStep(x) {
            if (!(x > 0)) {
                return 1;
            }
            var e = Math.pow(10, Math.floor(Math.log(x) / Math.LN10));
            var f = x / e;
            return (f <= 1 ? 1 : f <= 2 ? 2 : f <= 2.5 ? 2.5 : f <= 5 ? 5 : 10) * e;
        }

        // plotBandSet (thresholds, or the single chartColor band) -> ECharts axisLine colour stops (0..1).
        // Overlaps: the later band wins, like Highcharts drawing order. Gaps stay transparent.
        function speedoBandStops(min, max, bands) {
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

        // ECharts options from the same values as Highcharts (shownValue, minGauge, maxGauge, plotBandSet, udmObj, dateTime).
        function buildEChartsOptions(radiusPx) {
            var option = SnapChart.echartsBaseOptions({fontFamily: 'Verdana'});
            var min = parseFloat(minGauge), max = parseFloat(maxGauge);
            if (isNaN(min)) { min = 0; }
            if (isNaN(max) || max <= min) { max = min + 1; }
            // Highcharts: tickPixelInterval 30 along a 270 degree arc, labels every 2nd tick, 5 minor ticks per tick
            var arc = 1.5 * Math.PI * (radiusPx || 90);
            var step = speedoNiceStep((max - min) / Math.max(2, arc / 30));
            // startOnTick / endOnTick: the axis ends on round ticks (bands keep their own from/to)
            min = Math.floor(min / step + 1e-9) * step;
            max = Math.ceil(max / step - 1e-9) * step;
            var split = Math.max(1, Math.round((max - min) / step));
            var labelsColor = '#666666';
            option.tooltip.trigger = 'item';
            option.tooltip.snapHcTip = {hcFont: true, color: '#7cb5ec'};  // F41
            option.tooltip.formatter = function () {
                return '<div>Last Date and Time: ' + dateTime + '</div>';
            };
            option.series = [
                {   // pane background: light face with a grey rim
                    type: 'pie', silent: true, z: 0, radius: ['0%', '96%'], center: ['50%', '50%'], snapHcPane: {cy: 0.5, size: 0.98, k: [0, 1.05]},  // F10
                    label: {show: false}, labelLine: {show: false}, tooltip: {show: false}, emphasis: {disabled: true},
                    data: [{value: 1, itemStyle: {
                        color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [{offset: 0, color: '#FFFFFF'}, {offset: 1, color: '#E6E6E6'}]),
                        borderColor: '#CCCCCC', borderWidth: 1}}]
                },
                {
                    type: 'gauge', z: 3, snapHcSpeedo: true, emphasis: {disabled: true}, radius: '90%', center: ['50%', '50%'], snapHcPane: {cy: 0.5, size: 0.98, k: 1},  // F10
                    startAngle: 225, endAngle: -45,  // Highcharts pane -135..135
                    min: min, max: max, splitNumber: split,
                    axisLine: {lineStyle: {width: 10, color: speedoBandStops(min, max, plotBandSet)}},
                    splitLine: {distance: -16, length: 6, lineStyle: {width: 2, color: '#666666'}},
                    axisTick: {distance: -14, length: 4, splitNumber: 5, lineStyle: {width: 1, color: '#666666'}},
                    axisLabel: {
                        distance: 22, color: labelsColor, fontFamily: 'Verdana', fontSize: 11,
                        formatter: function (v) {
                            var k = Math.round((v - min) / step);
                            return (k % 2 === 0) ? String(Math.round(v * 1000) / 1000) : '';  // labels.step: 2
                        }
                    },
                    pointer: {icon: 'path://M-1,1L1,1L1,-5.6L0.5,-8L-0.5,-8L-1,-5.6Z', width: 2, length: '90%', offsetCenter: [0, '10%'], itemStyle: {color: '#000000'}},
                    anchor: {show: true, size: 10, itemStyle: {color: '#000000'}},
                    title: {offsetCenter: [0, '-45%'], color: labelsColor, fontSize: 12, fontFamily: '"Lucida Grande", "Lucida Sans Unicode", Arial, Helvetica, sans-serif'},
                    detail: {offsetCenter: [0, '35%'], fontSize: 12, fontWeight: 'bold', fontFamily: 'Verdana', color: '#000000',
                             formatter: function (v) { return String(v); }},
                    data: [{value: shownValue, name: (udmObj && udmObj.text) ? String(udmObj.text) : ''}]
                }
            ];
            return option;
        }

        // Context menu restyle (SnapChart.ctxMenuRestyle): chart colour = the no-threshold band; labels colour.
        function speedoRestyle(chart, change) {
            if (!change) {
                return;
            }
            if (change.chartColor) {
                chartColor = change.chartColor;
                for (var i = 0; i < (plotBandSet || []).length; i++) {
                    if (plotBandSet[i] && plotBandSet[i].id === 'noThrPlotBand') {
                        plotBandSet[i].color = change.chartColor;
                    }
                }
                var opt = chart.getOption().series[1];
                chart.setOption({series: [{}, {axisLine: {lineStyle: {color: speedoBandStops(opt.min, opt.max, plotBandSet)}}}]});
            }
            if (change.chartLabelsColor) {
                chart.setOption({series: [{}, {axisLabel: {color: change.chartLabelsColor}, title: {color: change.chartLabelsColor}}]});
                SnapChart.relayout(chart);  // F44: scale labels
            }
        }

        // Dispatcher: drawHighcharts is the original Highcharts code, run only when the widget uses Highcharts.
        function speedoDrawChart(drawHighcharts) {
            var lib = speedoChartLibrary();
            var containerSel = '#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartContainer';
            if (lib === 'echarts') {
                chartRef = null;
                var box = $(containerSel);
                var handle = SnapChart.create('echarts', containerSel, buildEChartsOptions(0.9 * Math.min(box.width(), box.height()) / 2));
                if (handle) {
                    box.off('snapChartRestyle').on('snapChartRestyle', function (e, change) {
                        speedoRestyle(handle.chart, change);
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

            if (fromGisExternalContent) {
                urlToCall = "<?= $superServiceMapProxy; ?>api/v1/?serviceUri=" + encodeServiceUri(fromGisExternalContentServiceUri) + "&format=json";

                $.ajax({
                    url: urlToCall,
                    type: "GET",
                    data: {},
                    async: true,
                    dataType: 'json',
                    success: function (geoJsonServiceData) {
                        $('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_infoButtonDiv a.info_source').hide();
                        $('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_infoButtonDiv i.gisDriverPin').show();

                        $('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_infoButtonDiv i.gisDriverPin').off('click');
                        $('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_infoButtonDiv i.gisDriverPin').click(function () {
                            if ($(this).attr('data-onMap') === 'false') {
                                if (fromGisMapRef.hasLayer(fromGisMarker)) {
                                    fromGisMarker.fire('click');
                                } else {
                                    fromGisMapRef.addLayer(fromGisMarker);
                                    fromGisMarker.fire('click');
                                }
                                $(this).attr('data-onMap', 'true');
                                $(this).html('near_me');
                                $(this).css('color', 'white');
                                $(this).css('text-shadow', '2px 2px 4px black');
                            } else {
                                fromGisMapRef.removeLayer(fromGisMarker);
                                $(this).attr('data-onMap', 'false');
                                $(this).html('navigation');
                                $(this).css('color', '#337ab7');
                                $(this).css('text-shadow', 'none');
                            }
                        });

                        metricData = {
                            "data": [
                                {
                                    "commit": {
                                        "author": {
                                            "IdMetric_data": fromGisExternalContentField,
                                            "computationDate": null,
                                            "value_num": null,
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
                                            "threshold": null,
                                            "thresholdEval": null,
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
                        if (geoJsonServiceData.hasOwnProperty("BusStop")) {
                            fatherNode = geoJsonServiceData.BusStop;
                        } else {
                            if (geoJsonServiceData.hasOwnProperty("Sensor")) {
                                fatherNode = geoJsonServiceData.Sensor;
                            } else {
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

                        if (numberPattern.test(geoJsonServiceData.realtime.results.bindings[0][fromGisExternalContentField].value)) {
                            if (integerPattern.test(geoJsonServiceData.realtime.results.bindings[0][fromGisExternalContentField].value)) {
                                metricData.data[0].commit.author.value_num = geoJsonServiceData.realtime.results.bindings[0][fromGisExternalContentField].value;
                                metricData.data[0].commit.author.metricType = "Intero";
                            } else {
                                metricData.data[0].commit.author.value_num = geoJsonServiceData.realtime.results.bindings[0][fromGisExternalContentField].value;
                                metricData.data[0].commit.author.metricType = "Float";
                            }
                        } else {
                            metricData.data[0].commit.author.value_text = geoJsonServiceData.realtime.results.bindings[0][fromGisExternalContentField].value;
                            metricData.data[0].commit.author.metricType = "Testuale";
                        }
                    },
                    error: function (errorData) {
                        console.log("Error in data retrieval");
                        console.log(JSON.stringify(errorData));
                    },
                    complete: function () {
                        if (udm !== null) {
                            udmObj = {
                                text: udm
                            }
                        }
                        populateWidget();
                    }
                });
            } else {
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

                switch (sm_based) {
                    case 'yes':
                        $.ajax({
                            url: "<?= $superServiceMapProxy?>" + rowParametersUrl,
                            //    url: rowParametersUrl,
                            type: "GET",
                            data: {},
                            async: true,
                            dataType: 'json',
                            success: function (data) {

                                if (data.Service) {
                                    var originalMetricType = data.Service.features[0].properties.realtimeAttributes[sm_field].data_type;
                                    udm = data.Service.features[0].properties.realtimeAttributes[sm_field].value_unit;
                                } else if (data.Sensor) {
                                    var originalMetricType = data.Sensor.features[0].properties.realtimeAttributes[sm_field].data_type;
                                    udm = data.Sensor.features[0].properties.realtimeAttributes[sm_field].value_unit;
                                }
                                if (data.realtime.results.bindings[0].measuredTime != null) {
                                    dateTime = data.realtime.results.bindings[0].measuredTime.value;
                                } else {
                                    dateTime = "n.a.";
                                }

                                metricData = {
                                    data: [
                                        {
                                            commit: {
                                                author: {
                                                    IdMetric_data: sm_field,
                                                    computationDate: null,
                                                    value_num: null,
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
                                                    threshold: null,
                                                    thresholdEval: null,
                                                    field1Desc: null,
                                                    field2Desc: null,
                                                    field3Desc: null,
                                                    hasNegativeValues: "1"
                                                }
                                            }
                                        }
                                    ]
                                };

                                switch (originalMetricType) {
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
                                if (udm !== null) {
                                    udmObj = {
                                        text: udm
                                    }
                                }
                                populateWidget();
                            },
                            error: function (errorData) {
                                metricData = null;
                                console.log("Error in data retrieval");
                                console.log(JSON.stringify(errorData));
                                if (firstLoad !== false) {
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
                            success: function (data) {
                                metricData = data;
                                needWebSocket = metricData.data[0].needWebSocket;
                                $("#" + widgetName + "_loading").css("display", "none");
                                $("#" + widgetName + "_content").css("display", "block");
                                if (udm !== null) {
                                    udmObj = {
                                        text: udm
                                    }
                                }
                                if (data.data[0].commit.author != null) {
                                    if (data.data[0].commit.author.computationDate != null) {
                                        dateTime = data.data[0].commit.author.computationDate;
                                    } else {
                                        dateTime = "n.a.";
                                    }
                                }
                                populateWidget();

                            /*    if (needWebSocket) {
                                    if (webSocket == null) {
                                        openWs();
                                    }
                                }   */
                            },
                            error: function (errorData) {
                                metricData = null;
                                console.log("Error in data retrieval");
                                console.log(JSON.stringify(errorData));
                                if (firstLoad !== false) {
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
                            success: function (data) {

                                if (parseFloat(data[0].variableValue) !== 'NaN') {
                                    originalMetricType = 'float';
                                } else {
                                    if (parseInt(data[0].variableValue) !== 'NaN') {
                                        originalMetricType = 'integer';
                                    } else {
                                        originalMetricType = 'string';
                                    }
                                }

                                udm = data[0].variableUnit;
                                if (dateTime == null) {
                                    dateTime = "n.a.";
                                }

                                metricData = {
                                    data: [
                                        {
                                            commit: {
                                                author: {
                                                    IdMetric_data: sm_field,
                                                    computationDate: null,
                                                    value_num: null,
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
                                                    threshold: null,
                                                    thresholdEval: null,
                                                    field1Desc: null,
                                                    field2Desc: null,
                                                    field3Desc: null,
                                                    hasNegativeValues: "1"
                                                }
                                            }
                                        }
                                    ]
                                };

                                switch (originalMetricType) {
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
                                if (udm !== null) {
                                    udmObj = {
                                        text: udm
                                    }
                                }
                                populateWidget();
                            },
                            error: function (errorData) {
                                metricData = null;
                                console.log("Error in data retrieval");
                                console.log(JSON.stringify(errorData));
                                if (firstLoad !== false) {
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
                            success: function (data) {

                                if (parseFloat(data[0].value) !== 'NaN') {
                                    originalMetricType = 'float';
                                } else {
                                    if (parseInt(data[0].value) !== 'NaN') {
                                        originalMetricType = 'integer';
                                    } else {
                                        originalMetricType = 'string';
                                    }
                                }

                            //    udm = data[0].variableUnit;
                                udm = data[0].valueUnit;
                                if (data[0].dataTime != null) {
                                    dateTime = new Date(data[0].dataTime).toUTCString();
                                } else {
                                    dateTime = "n.a.";
                                }

                                metricData = {
                                    data: [
                                        {
                                            commit: {
                                                author: {
                                                    IdMetric_data: sm_field,
                                                    computationDate: null,
                                                    value_num: null,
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
                                                    threshold: null,
                                                    thresholdEval: null,
                                                    field1Desc: null,
                                                    field2Desc: null,
                                                    field3Desc: null,
                                                    hasNegativeValues: "1"
                                                }
                                            }
                                        }
                                    ]
                                };

                                switch (originalMetricType) {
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
                                if (udm !== null) {
                                    udmObj = {
                                        text: udm
                                    }
                                }
                                populateWidget();
                            },
                            error: function (errorData) {
                                metricData = null;
                                console.log("Error in data retrieval");
                                console.log(JSON.stringify(errorData));
                                if (firstLoad !== false) {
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
                timeToReload = widgetData.params.frequency_w;
                hasTimer = widgetData.params.hasTimer;
                widgetTitle = widgetData.params.title_w;
                widgetHeaderColor = widgetData.params.frame_color_w;
                widgetHeaderFontColor = widgetData.params.headerFontColor;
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

                if (((embedWidget === true) && (embedWidgetPolicy === 'auto')) || ((embedWidget === true) && (embedWidgetPolicy === 'manual') && (showTitle === "no")) || ((embedWidget === false) && (showTitle === "no"))) {
                    showHeader = false;
                } else {
                    showHeader = true;
                }

                if ((metricNameFromDriver === "undefined") || (metricNameFromDriver === undefined) || (metricNameFromDriver === "null") || (metricNameFromDriver === null)) {
                    metricName = "<?= escapeForJS($_REQUEST['id_metric']) ?>";
                    widgetTitle = widgetData.params.title_w;
                    widgetHeaderColor = widgetData.params.frame_color_w;
                    widgetHeaderFontColor = widgetData.params.headerFontColor;
                } else {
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

                if (firstLoad === false) {
                    showWidgetContent(widgetName);
                } else {
                    setupLoadingPanel(widgetName, widgetContentColor, firstLoad);
                }

                //Nuova versione
                if (('<?= sanitizeJsonRelaxed2($_REQUEST['styleParameters']) ?>' !== "") && ('<?= sanitizeJsonRelaxed2($_REQUEST['styleParameters']) ?>' !== "null")) {
                    styleParameters = JSON.parse('<?= sanitizeJsonRelaxed2($_REQUEST['styleParameters']) ?>');
                }

                if ('<?= sanitizeJsonRelaxed2($_REQUEST['parameters']) ?>'.length > 0) {
                    widgetParameters = JSON.parse('<?= sanitizeJsonRelaxed2($_REQUEST['parameters']) ?>');
                }

                udm = "<?= escapeForJS($_REQUEST['udm']) ?>";
                sizeRowsWidget = parseInt("<?= escapeForJS($_REQUEST['size_rows']) ?>");

                if (widgetParameters !== null && widgetParameters !== undefined) {
                    if (widgetParameters.hasOwnProperty("thresholdObject")) {
                        thresholdObject = widgetParameters.thresholdObject;
                        hasThresholds = true;
                    }
                }

                loadData();

                $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>").on('customResizeEvent', function(event){
                    resizeWidget();
                     SnapChart.resize('#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>_chartContainer'); // patches-echarts: was .highcharts().reflow()
                });	

                $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>").off('updateFrequency');
                $("#<?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>").on('updateFrequency', function(event){
                        clearInterval(countdownRef);
                        timeToReload = event.newTimeToReload;
                        countdownRef = startCountdown(widgetName, timeToReload, <?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>, metricNameFromDriver, widgetTitleFromDriver, widgetHeaderColorFromDriver, widgetHeaderFontColorFromDriver, fromGisExternalContent, fromGisExternalContentServiceUri, fromGisExternalContentField, fromGisExternalContentRange, fromGisMarker, fromGisMapRef, fromGisFakeId);  
                });

                countdownRef = startCountdown(widgetName, timeToReload, <?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>, metricNameFromDriver, widgetTitleFromDriver, widgetHeaderColorFromDriver, widgetHeaderFontColorFromDriver, fromGisExternalContent, fromGisExternalContentServiceUri, fromGisExternalContentField, fromGisExternalContentRange, fromGisMarker, fromGisMapRef, fromGisFakeId);    
                
                
                
            },
            error: function(errorData)
            {
        
            }
        });

        //Web socket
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
                        //    <?= str_replace('.', '_', str_replace('-', '_', $_REQUEST['name_w'])) ?>(firstLoad, metricNameFromDriver, widgetTitleFromDriver, widgetHeaderColorFromDriver, widgetHeaderFontColorFromDriver, fromGisExternalContent, fromGisExternalContentServiceUri, fromGisExternalContentField, fromGisExternalContentRange, fromGisMarker, fromGisMapRef, fromGisFakeId);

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
                                udmObj = null;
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

    });//Fine document.ready            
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
        
