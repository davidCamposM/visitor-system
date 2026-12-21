<?php

/*
 * Revisión del servidor de la Facultad (paso 9.4). Se sube a www/visitas, se abre una vez con
 * https://<sitio>/visitas/server-check.php y se BORRA enseguida.
 *
 * Responde, sin mostrar ninguna clave: si PHP sabe que el pedido llegó por HTTPS, si está la
 * extensión zip (el Excel), si OPcache nota los archivos nuevos (la actualización por renombre),
 * si PHP puede escribir en storage y en la carpeta temporal, y si se conecta a la base de datos
 * con el .env de la carpeta privada.
 */

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$private = __DIR__.'/../visitas-privado';
$yes = fn (bool $value) => $value ? 'sí' : 'NO';
$lines = [];

$lines[] = 'Revisión del servidor, '.date('d-m-Y H:i:s');
$lines[] = 'PHP: '.PHP_VERSION;
$lines[] = 'PHP ve el HTTPS: '.$yes(($_SERVER['HTTPS'] ?? '') !== '' && strtolower($_SERVER['HTTPS']) !== 'off');
$lines[] = 'Extensión zip (Excel): '.$yes(extension_loaded('zip'));
$lines[] = 'Extensión intl: '.$yes(extension_loaded('intl'));

$opcache = filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOLEAN);
$lines[] = 'OPcache activo: '.$yes($opcache);
if ($opcache) {
    $lines[] = '  revisa si los archivos cambian (validate_timestamps): '.$yes(filter_var(ini_get('opcache.validate_timestamps'), FILTER_VALIDATE_BOOLEAN));
    $lines[] = '  cada cuántos segundos (revalidate_freq): '.ini_get('opcache.revalidate_freq');
}

$temp = sys_get_temp_dir();
$probe = @tempnam($temp, 'visitas');
$lines[] = 'Carpeta temporal escribible: '.$yes($probe !== false && is_file($probe));
if ($probe !== false) {
    @unlink($probe);
}

foreach (['storage/framework/views', 'storage/logs'] as $folder) {
    $lines[] = "Puede escribir en visitas-privado/{$folder}: ".$yes(is_dir("{$private}/{$folder}") && is_writable("{$private}/{$folder}"));
}

$envFile = $private.'/.env';
$lines[] = 'Puede leer visitas-privado/.env: '.$yes(is_readable($envFile));

if (is_readable($envFile)) {
    $env = [];
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (preg_match('/^\s*(DB_[A-Z]+)\s*=\s*(.*)$/', $line, $match)) {
            $env[$match[1]] = trim($match[2], " \t\"'");
        }
    }

    try {
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $env['DB_HOST'] ?? 'localhost', $env['DB_PORT'] ?? '3306', $env['DB_DATABASE'] ?? ''),
            $env['DB_USERNAME'] ?? '',
            $env['DB_PASSWORD'] ?? '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5],
        );
        $lines[] = 'Conexión a la base de datos: sí ('.$pdo->query('SELECT VERSION()')->fetchColumn().')';
        $lines[] = 'Tablas en la base: '.$pdo->query('SHOW TABLES')->rowCount();
    } catch (Throwable $exception) {
        // El mensaje de MariaDB dice qué falló (usuario, base, servidor), nunca la contraseña.
        $lines[] = 'Conexión a la base de datos: NO ('.$exception->getMessage().')';
    }
}

$lines[] = '';
$lines[] = 'Listo. Ahora BORRA este archivo del servidor (www/visitas/server-check.php).';

echo implode("\n", $lines), "\n";
