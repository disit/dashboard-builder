<?php
/* Dashboard Builder.
   Copyright (C) 2017 DISIT Lab https://www.disit.org - University of Florence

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

    $envFileContent = parse_ini_file("conf/environment.ini"); 
    $activeEnv = $envFileContent["environment"]["value"];
   
    $filesList = scandir("../conf/");
    $j = 0;
    
    for($i = 0; $i < count($filesList); $i++)
    {
        if(($filesList[$i] != ".")&&($filesList[$i] != "..")&&($filesList[$i] != "environment.ini")&&(substr($filesList[$i], -4)=='.ini'))
        {
            $fileContent = parse_ini_file("../conf/" . $filesList[$i]);
           
            foreach($fileContent as $key => $value) 
            {
                if(($key != "fileDesc")&&($key != "customForm"))
                {
                    if(is_array($value))
                    {
                        $varName = $key;
                        $env = getenv("DBB_".strtoupper($key));
                        if($env===FALSE)
                          $$varName = $fileContent[$key][$activeEnv];
                        else
                          $$varName = $env;
                    }
                }
            }
           $j++;
        }
    }

    if($ssoEndpointsFromUrl=='yes') {
      //infer SSO settings from URL
      $http_host='main.snap4city.org';
      if(isset($_SERVER['HTTP_X_FORWARDED_HOST'])) {
        $http_host=$_SERVER['HTTP_X_FORWARDED_HOST'];
      } else if(isset($_SERVER['HTTP_HOST'])) {
        $http_host=$_SERVER['HTTP_HOST'];
      }
      if(strpos($http_host, '192.168.') === false && strpos($http_host, 'localhost') === false) {
        $h=explode('.',$http_host);
        unset($h[0]);
        $http_domain = implode('.', $h);
      } else {
        $http_domain='snap4city.org';
      }

      if($http_host=='main.snap4city.org')
        $appUrl = "https://$http_host"; //'https://main.snap4city.org';
      else if(strpos($http_host, '192.168.') === 0 || strpos($http_host, 'localhost') === 0)
        $appUrl = "http://$http_host/dashboardSmartCity"; //'https://main.snap4city.org';
      else
        $appUrl = "https://$http_host/dashboardSmartCity"; //'https://main.snap4city.org';

      $ssoEndpoint = "https://www.$http_domain";
      $ssoTokenEndpoint = "https://www.$http_domain/auth/realms/master/protocol/openid-connect/token";
      $ssoAuthorizationEndpoint = "https://www.$http_domain/auth/realms/master/protocol/openid-connect/auth";
      $ssoUserinfoEndpoint = "https://www.$http_domain/auth/realms/master/protocol/openid-connect/userinfo";
      $ssoJwksUri = "https://www.$http_domain/auth/realms/master/protocol/openid-connect/certs";
      $ssoIssuer = "https://www.$http_domain/auth/realms/master";
      $ssoEndSessionEndpoint = "https://www.$http_domain/auth/realms/master/protocol/openid-connect/logout";
    }

    if(!isset($highchartsUrl)) {
        $highchartsUrl = "https://code.highcharts.com/9.1.2";
        // $highchartsUrl = "../js/highcharts-9/code";
    }

    // --- Highcharts -> ECharts migration (patches-echarts) ---
    // highchartsEnabled: licence switch, set in conf/*.ini (or env DBB_HIGHCHARTSENABLED).
    // Not set = true, so existing installations keep working unchanged.
    $highchartsEnabled = isset($highchartsEnabled) ? filter_var($highchartsEnabled, FILTER_VALIDATE_BOOLEAN) : true;
    // chartLibraryDefault: library for widgets with no saved choice. Applied at render time, never saved.
    // Not set or invalid = highcharts when it is enabled (no visual change), echarts otherwise.
    if (!isset($chartLibraryDefault) || !in_array($chartLibraryDefault, array('echarts', 'highcharts'), true)) {
        $chartLibraryDefault = $highchartsEnabled ? 'highcharts' : 'echarts';
    }
    // Highcharts disabled: the pages keep their <script> tags but get empty local stubs, so no Highcharts code is loaded.
    if (!$highchartsEnabled) {
        $highchartsUrl = "../js/chartlib/highcharts-disabled";
    }
    // Widget types that have an ECharts version. The "Chart library" choice in More options is shown only for these.
    $chartLibraryEChartsWidgets = array('widgetPieChart', 'widgetBarSeries', 'widgetRadarSeries', 'widgetLineSeries', 'widgetSpeedometer', 'widgetGaugeChart', 'widgetTimeTrend', 'widgetTimeTrendCompare', 'widgetCurvedLineSeries');  // Phase 1: PieChart pilot; Phase 2: BarSeries, RadarSeries, LineSeries, Speedometer, GaugeChart; Phase 3: TimeTrend, TimeTrendCompare; Phase 4: CurvedLineSeries
    // --- end patches-echarts ---
    require_once 'common.php';

    if(isset($storeSessionOnDB) && $storeSessionOnDB=='yes') {
    include_once('management/session_handler.php');
    $session_handler = new DBSessionHandler($host, $username, $password, $dbname);
    session_set_save_handler($session_handler, true);
    }
    
    if(isset($_GET['setOrg'])) {
        setcookie("organization", $_GET['setOrg'], time() + (86400), "/", $cookieDomain); // 86400 = 1 day
    }

