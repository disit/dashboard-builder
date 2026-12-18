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

include '../config.php';
require '../sso/autoload.php';
use Jumbojett\OpenIDConnectClient;
if (!isset($_SESSION)) {
    session_start();
}

if(isset($_SESSION['refreshToken'])) {
    $oidc = new OpenIDConnectClient($ssoEndpoint, $ssoClientId, $ssoClientSecret);
    $oidc->providerConfigParam(array('token_endpoint' => $ssoTokenEndpoint));
    $tkn = $oidc->refreshToken($_SESSION['refreshToken']);
    $accessToken = $tkn->access_token;
    $_SESSION['refreshToken'] = $tkn->refresh_token;
}
session_write_close();

if(isset($_GET['url'])) {
  //TBD validate url
  $apiUrl=$_GET['url'];
} else {
  $uri = $_SERVER['REQUEST_URI'];
  $p = strpos($uri,'superservicemapProxy.php/');
  $x =  substr($uri, $p+strlen('superservicemapProxy.php/'));
  if(substr($x,0,6)=='api/v1') {
    $apiUrl = $superServiceMapUrlPrefix . $x;
  } else   if(substr($x,0,7)=='/api/v1') {
    $apiUrl = $superServiceMapUrlPrefix . $x;
  } else if(substr($x,0,7)=='http://' || substr($x,0,8)=='https://') {
    //TBD validate url
    $apiUrl=$x;
  }  else if(substr($x,0,6)=='http:/') {
    //TBD validate url
    $apiUrl="http://".substr($x,6);
  } else if(substr($x,0,7)=='https:/') {
    //TBD validate url
    $apiUrl="https://".substr($x,7);
  }
}

if (!isset($apiUrl) || !is_string($apiUrl)) {
    http_response_code(400);
    exit('');
}
if(isset($superServiceMapAllowedPrefixes) || (isset($forceSuperServiceMapPrefix) && $forceSuperServiceMapPrefix=="true")) {
  $allowedPrefixes = isset($superServiceMapAllowedPrefixes) ? explode('|',$superServiceMapAllowedPrefixes) : [] ;
  $allowedPrefixes[] = $superServiceMapUrlPrefix;
	
  if (!is_array($allowedPrefixes)
    || !proxyIsAllowedUrl($apiUrl, $allowedPrefixes)) {
    error_log("ERROR superServiceMapProxy: URL $apiUrl not authorized ".json_encode($allowedPrefixes));
    http_response_code(403);
    exit('not authorized URL');
  }
} else {
  $parts = parse_url($apiUrl);

  $isCompleteUrl =
    $parts !== false
    && isset($parts['scheme'], $parts['host'])
    && in_array(strtolower($parts['scheme']), ['http', 'https'], true)
    && filter_var($apiUrl, FILTER_VALIDATE_URL) !== false
    && !isset($parts['user'])
    && !isset($parts['pass']);

  if (!$isCompleteUrl) {
    error_log("ERROR superServiceMapProxy: URL $apiUrl not valid");
    http_response_code(400);
    exit('URL not valid');
  }
}

$options = [
    'http' => [
        'method'          => 'GET',
        'timeout'         => 60,
        'ignore_errors'   => true,
        'follow_location' => 0,
        'max_redirects'   => 0
    ]
];

if (isset($accessToken)) {
    $options['http']['header'] =
        "Authorization: Bearer " . $accessToken . "\r\n";
}

$context = stream_context_create($options);
$result = @file_get_contents($apiUrl, false, $context);

if ($result === false) {
    http_response_code(502);
    exit;
}

header('Content-Type: application/json');
echo $result;

/*if(isset($apiUrl)) {
  if(substr($apiUrl,0,7)!='http://' && substr($apiUrl,0,8)!='https://') {
    error_log("ERROR superServiceMapProxy invalid url $apiUrl");
    return;
  }
  if(isset($forceSuperServiceMapPrefix) && $forceSuperServiceMapPrefix=="true") {
    if(substr($apiUrl,0,strlen($superServiceMapUrlPrefix))!=$superServiceMapUrlPrefix) {
      error_log("ERROR superServiceMapProxy not valid $apiUrl prefix");
      return;
    }
  }
      
  $options = array(
      'http' => array(
          'method' => 'GET',
          'timeout' => 60,
          'ignore_errors' => true
      )
  );
  if(isset($accessToken)) {
    $options['http']['header'] = "Authorization: Bearer $accessToken\r\n";
  }
  
  $context = stream_context_create($options);
  $result = file_get_contents($apiUrl, false, $context);
  header("Content-Type: application/json");
  echo $result;
}*/

function proxyNormalizePath($path)
{
    if (preg_match('/%(?![0-9a-f]{2})/i', $path)) {
        return false;
    }

    // Decodifica anche codifiche annidate e rifiuta traversal e backslash.
    for ($i = 0; $i < 10; $i++) {
        if (preg_match('~(^|/)\.{1,2}(/|$)|\\\\~', $path)) {
            return false;
        }

        $decoded = rawurldecode($path);
        if ($decoded === $path) {
            return $path;
        }

        $path = $decoded;
    }

    // Rifiuta codifiche annidate anomale rimaste dopo i passaggi.
    if (preg_match('/%(?:2f|5c|2e)/i', $path)) {
        return false;
    }

    return $path;
}

function proxyIsAllowedUrl($url, $allowedPrefixes)
{
    $target = parse_url($url);

    if ($target === false
        || empty($target['scheme'])
        || empty($target['host'])
        || isset($target['user'])
        || isset($target['pass'])
        || isset($target['fragment'])) {
        return false;
    }

    $scheme = strtolower($target['scheme']);
    if ($scheme !== 'http' && $scheme !== 'https') {
        return false;
    }

    $targetPort = isset($target['port'])
        ? (int)$target['port']
        : ($scheme === 'https' ? 443 : 80);

    $targetPath = proxyNormalizePath(
        isset($target['path']) ? $target['path'] : '/'
    );

    if ($targetPath === false) {
        return false;
    }

    foreach ($allowedPrefixes as $prefix) {
        $allowed = parse_url($prefix);

        if ($allowed === false
            || empty($allowed['scheme'])
            || empty($allowed['host'])
            || isset($allowed['user'])
            || isset($allowed['pass'])
            || isset($allowed['query'])
            || isset($allowed['fragment'])) {
            continue;
        }

        $allowedScheme = strtolower($allowed['scheme']);
        $allowedPort = isset($allowed['port'])
            ? (int)$allowed['port']
            : ($allowedScheme === 'https' ? 443 : 80);

        if ($scheme !== $allowedScheme
            || strtolower($target['host']) !== strtolower($allowed['host'])
            || $targetPort !== $allowedPort) {
            continue;
        }

        $allowedPath = proxyNormalizePath(
            isset($allowed['path']) ? $allowed['path'] : '/'
        );

        if ($allowedPath === false) {
            continue;
        }

        $basePath = rtrim($allowedPath, '/');

        // Il prefisso vuoto o "/" autorizza tutti i percorsi di quell'host.
        if ($basePath === '') {
            return true;
        }

        // Il confronto rispetta il confine del percorso:
        // "/api/v1/" non autorizza "/api/v10/".
        if ($targetPath === $basePath
            || strpos($targetPath, $basePath . '/') === 0) {
            return true;
        }
    }

    return false;
}
