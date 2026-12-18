<?php

/*
 * Hostinger layout:
 *   /domains/<domain>/booking-app/          ← the application (NOT web-accessible)
 *   /domains/<domain>/public_html/booking/  ← this folder: only the public files
 * If you put the app somewhere else, change APP_DIR below.
 */

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

const APP_DIR = __DIR__.'/../../booking-app';

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = APP_DIR.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require APP_DIR.'/vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once APP_DIR.'/bootstrap/app.php';

// The public files live here, not in booking-app/public.
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
