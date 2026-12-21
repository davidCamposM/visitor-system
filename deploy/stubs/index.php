<?php

/*
 * Entrada del sistema en el servidor de la Facultad (paso 9.3). La arma deploy/package.sh: va en
 * la carpeta pública www/visitas, en lugar del public/index.php del proyecto.
 *
 * SFTP solo permite escribir dentro de la carpeta pública, así que la parte privada está al lado,
 * en www/visitas-privado, bloqueada para internet por su .htaccess:
 *   - version-__VERSION__/  el código de esta versión;
 *   - .env y storage/       la configuración y los archivos del sistema, compartidos por todas
 *                           las versiones (se suben una sola vez).
 * Cambiar de versión es cambiar de carpeta pública: cada index.php apunta a su propio código.
 */

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$private = __DIR__.'/../visitas-privado';
$code = $private.'/version-__VERSION__';

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = $private.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require $code.'/vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once $code.'/bootstrap/app.php';

$app->usePublicPath(__DIR__);
$app->useEnvironmentPath($private);
$app->useStoragePath($private.'/storage');

$app->handleRequest(Request::capture());
