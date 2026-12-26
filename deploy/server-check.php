<?php

/*
 * Revisión del servidor de la Facultad. Se sube a www/visitas (al actualizar, a www/visitas-nueva), se abre
 * con https://<sitio>/visitas/server-check.php y se BORRA enseguida.
 *
 * Compara lo que llegó al servidor con el paquete, sin mostrar ninguna clave:
 *   - cada archivo, con la huella anotada en archivos.sha256 (la escribe deploy/file-list.sh);
 *   - la configuración: el .env de la carpeta privada;
 *   - la base de datos: tablas, migraciones y cuenta de administrador;
 *   - el servidor: HTTPS, permisos para escribir, extensiones, un Excel de prueba y OPcache.
 *
 * Arriba va el resultado. Cada punto es "bien", "AVISO" (funciona, pero hay algo que saber) o
 * "FALLA" (hay que corregirlo).
 */

use App\Adapters\XlsxWriter;
use Carbon\CarbonImmutable;
use Dotenv\Dotenv;
use Dotenv\Exception\ExceptionInterface;

ini_set('display_errors', '0'); // Los errores de PHP muestran rutas del servidor.
date_default_timezone_set('America/Santiago');
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

if (function_exists('set_time_limit')) {
    set_time_limit(120); // Son miles de archivos.
}

$public = __DIR__;
$private = dirname(__DIR__).'/visitas-privado';

$sections = [];
$counts = ['bien' => 0, 'AVISO' => 0, 'FALLA' => 0];
$say = function (string $section, string $level, string $text, array $details = []) use (&$sections, &$counts): void {
    $counts[$level]++;
    $sections[$section][] = sprintf('  %-5s  %s', $level, $text);
    foreach (array_slice($details, 0, 20) as $detail) {
        $sections[$section][] = "         - {$detail}";
    }
    if (count($details) > 20) {
        $sections[$section][] = '         - … y '.(count($details) - 20).' más';
    }
};
$number = fn (int $value) => number_format($value, 0, ',', '.');

// --- Archivos ------------------------------------------------------------------------------------

// La versión que abre la entrada pública; si todavía no se sube, la más nueva de la carpeta privada.
$version = '';
if (preg_match("#'/version-([^']+)'#", (string) @file_get_contents($public.'/index.php'), $match)) {
    $version = $match[1];
} elseif ($folders = glob($private.'/version-*', GLOB_ONLYDIR)) {
    natsort($folders);
    $version = substr(basename(end($folders)), strlen('version-'));
}
$code = "{$private}/version-{$version}";

$expected = []; // Archivo del paquete => huella.
$lists = ['tablas' => [], 'storage' => []];
foreach (@file($code.'/archivos.sha256', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
    if (preg_match('/^# (tablas|storage): (.+)$/', $line, $match)) {
        $lists[$match[1]] = explode(' ', $match[2]);
    } elseif (preg_match('/^([0-9a-f]{64})  (.+)$/', $line, $match)) {
        $expected[$match[2]] = $match[1];
    }
}

// Dónde queda cada archivo del paquete en el servidor. La carpeta pública es la de esta página:
// al actualizar se llama visitas-nueva.
$locate = fn (string $name) => str_starts_with($name, 'visitas/')
    ? $public.substr($name, strlen('visitas'))
    : $private.substr($name, strlen('visitas-privado'));

$publicPending = false;
if ($expected === []) {
    $say('Archivos', 'FALLA', "No está la lista de archivos (visitas-privado/version-{$version}/archivos.sha256): súbela y vuelve a abrir esta página");
} else {
    $groups = ["Código de la versión {$version}" => [], 'Carpeta pública' => []];
    foreach ($expected as $name => $hash) {
        $groups[str_starts_with($name, 'visitas/') ? 'Carpeta pública' : "Código de la versión {$version}"][$name] = $hash;
    }

    foreach ($groups as $title => $files) {
        $problems = [];
        $missing = 0;
        foreach ($files as $name => $hash) {
            $file = $locate($name);
            if (! is_file($file)) {
                $problems[] = "falta: {$name}";
                $missing++;
            } elseif (! is_readable($file)) {
                $problems[] = "PHP no lo puede leer: {$name}";
            } elseif (hash_file('sha256', $file) !== $hash) {
                $problems[] = "distinto al del paquete: {$name}";
            }
        }

        if ($title === 'Carpeta pública' && $missing === count($files)) {
            $publicPending = true;
            $say('Archivos', 'AVISO', 'La carpeta pública todavía no está subida');

            continue;
        }

        $total = count($files);
        $say(
            'Archivos',
            $problems === [] ? 'bien' : 'FALLA',
            "{$title}: {$number($total - count($problems))} de {$number($total)} archivos iguales a los del paquete",
            $problems,
        );
    }

    // Lo que no es del paquete: por ejemplo, una carpeta arrastrada al lugar equivocado.
    $extra = [];
    foreach (['visitas' => $public, "visitas-privado/version-{$version}" => $code] as $prefix => $folder) {
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY,
            RecursiveIteratorIterator::CATCH_GET_CHILD,
        );
        foreach ($items as $item) {
            $name = $prefix.substr($item->getPathname(), strlen($folder));
            if ($item->isFile() && ! isset($expected[$name])) {
                $extra[] = $name;
            }
        }
    }
    $extra = array_values(array_diff($extra, ['visitas/server-check.php', "visitas-privado/version-{$version}/archivos.sha256"]));
    if ($extra !== []) {
        $say('Archivos', 'AVISO', count($extra) === 1 ? 'Hay 1 archivo que no es del paquete' : "Hay {$number(count($extra))} archivos que no son del paquete", $extra);
    }
}

// --- Configuración -------------------------------------------------------------------------------

$env = null;
if (! is_readable($private.'/.env')) {
    $say('Configuración', 'FALLA', 'PHP no puede leer visitas-privado/.env: revisa que esté subido y con permiso 644');
} else {
    try {
        // El mismo lector que usa el sistema: si aquí se entiende el .env, allá también.
        @include_once $code.'/vendor/autoload.php';
        $env = Dotenv::parse((string) file_get_contents($private.'/.env'));
    } catch (ExceptionInterface) {
        // Sin el mensaje original: cita el valor mal escrito, que puede ser la contraseña.
        $say('Configuración', 'FALLA', 'El .env tiene un valor mal escrito: los que llevan espacios o signos van entre comillas');
    } catch (Error) {
        $say('Configuración', 'FALLA', 'No se pudo revisar el .env ni la base de datos: faltan archivos del código');
    }
}

if ($env !== null) {
    $problems = array_keys(array_filter([
        'APP_ENV debe ser production' => ($env['APP_ENV'] ?? '') !== 'production',
        'APP_DEBUG debe ser false: si no, cualquiera ve los errores internos' => ($env['APP_DEBUG'] ?? '') !== 'false',
        'falta la llave APP_KEY' => ! str_starts_with($env['APP_KEY'] ?? '', 'base64:'),
        'APP_URL debe empezar con https:// y terminar en /visitas' => ! preg_match('#^https://[^/]+/visitas/?$#', $env['APP_URL'] ?? ''),
        'CACHE_STORE debe ser database: ahí se cuentan los intentos de ingreso de cada cuenta' => ($env['CACHE_STORE'] ?? 'database') !== 'database',
    ]));
    $say('Configuración', $problems === [] ? 'bien' : 'FALLA', $problems === [] ? 'El .env es el de producción' : 'El .env tiene valores que corregir', $problems);
}

// --- Base de datos -------------------------------------------------------------------------------

if ($env !== null) {
    try {
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $env['DB_HOST'] ?? 'localhost', $env['DB_PORT'] ?? '3306', $env['DB_DATABASE'] ?? ''),
            $env['DB_USERNAME'] ?? '',
            $env['DB_PASSWORD'] ?? '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5],
        );
        $say('Base de datos', 'bien', 'El sistema entra a la base ('.$pdo->query('SELECT VERSION()')->fetchColumn().')');

        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $compare = function (string $title, array $wanted, array $found) use ($say): void {
            $missing = array_map(fn (string $name) => "falta: {$name}", array_values(array_diff($wanted, $found)));
            $say('Base de datos', $missing === [] && $wanted !== [] ? 'bien' : 'FALLA', sprintf('%s: %d de %d', $title, count($wanted) - count($missing), count($wanted)), $missing);
        };
        if ($expected !== []) {
            $compare('Tablas', $lists['tablas'], $tables);
        }
        $compare(
            'Migraciones aplicadas',
            array_map(fn (string $file) => basename($file, '.php'), glob($code.'/database/migrations/*.php') ?: []),
            in_array('migrations', $tables, true) ? $pdo->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_COLUMN) : [],
        );

        $hasAdmin = in_array('users', $tables, true)
            && $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn() > 0;
        $say('Base de datos', $hasAdmin ? 'bien' : 'FALLA', $hasAdmin ? 'Hay una cuenta de administrador activa' : 'No hay ninguna cuenta de administrador activa');
    } catch (PDOException $exception) {
        // Con palabras propias: el mensaje original muestra el usuario de la base.
        $reason = match ((int) ($exception->errorInfo[1] ?? $exception->getCode())) {
            1045 => 'el usuario o la contraseña no son correctos (DB_USERNAME y DB_PASSWORD del .env)',
            1044, 1049 => 'la base no existe o el usuario no tiene permiso en ella (DB_DATABASE del .env)',
            2002, 2006 => 'no se encuentra el servidor de la base (DB_HOST del .env)',
            default => 'error '.($exception->errorInfo[1] ?? $exception->getCode()),
        };
        $say('Base de datos', 'FALLA', "No se pudo entrar a la base de datos: {$reason}");
    }
}

// --- Servidor ------------------------------------------------------------------------------------

$https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
if ($https !== '' && $https !== 'off') {
    $say('Servidor', 'bien', 'PHP ve el HTTPS');
} else {
    $say('Servidor', 'FALLA', 'PHP no ve el HTTPS. Si abriste esta página con http://, ábrela con https://; si ya era https://, avisa antes de seguir');
}

// Escribir de verdad, y no solo preguntar por el permiso: el servidor puede tener otros bloqueos.
$canWrite = function (string $folder): bool {
    $probe = $folder.'/.revision-'.bin2hex(random_bytes(4));
    $written = @file_put_contents($probe, 'x') === 1;
    @unlink($probe);

    return $written;
};
$blocked = array_values(array_filter($lists['storage'], fn (string $folder) => ! $canWrite($locate($folder))));
if ($lists['storage'] !== []) {
    $say('Servidor', $blocked === [] ? 'bien' : 'FALLA', $blocked === []
        ? 'PHP puede escribir en las '.count($lists['storage']).' carpetas de storage'
        : 'PHP no puede escribir en estas carpetas: revisa que existan y tengan permiso 777', $blocked);
}
$tempWorks = $canWrite(sys_get_temp_dir());
$say('Servidor', $tempWorks ? 'bien' : 'FALLA', $tempWorks
    ? 'PHP puede escribir en la carpeta temporal'
    : 'PHP no puede escribir en la carpeta temporal del servidor (la necesita el Excel)');

// Las extensiones que piden esta versión y sus dependencias, y la de la base de datos.
$extensions = ['pdo_mysql'];
$lock = json_decode((string) @file_get_contents($code.'/composer.lock'), true);
foreach ([$lock['platform'] ?? [], ...array_column($lock['packages'] ?? [], 'require')] as $needed) {
    foreach (array_keys($needed) as $name) {
        if (str_starts_with($name, 'ext-')) {
            $extensions[] = substr($name, strlen('ext-'));
        }
    }
}
$missing = array_values(array_unique(array_filter($extensions, fn (string $name) => ! extension_loaded($name))));
$say('Servidor', $missing === [] ? 'bien' : 'FALLA', $missing === [] ? 'PHP '.PHP_VERSION.' tiene las extensiones necesarias' : 'Faltan extensiones de PHP', $missing);

// Un Excel de verdad, con lo mismo que usa "Descargar Excel". Si faltan archivos del código, ya se dijo arriba.
if (class_exists(XlsxWriter::class)) {
    $excel = null;
    try {
        $excel = (new XlsxWriter(sys_get_temp_dir()))->write('Revisión', ['Fecha' => 12, 'Texto' => 30], [[CarbonImmutable::today(), 'Ñandú']]);
        // La primera pieza, leída como la lee Excel: su ficha dice cuánto ocupa comprimida.
        $bytes = (string) file_get_contents($excel);
        $piece = unpack('a4mark/x14/Vsize/x4/vname', $bytes);
        $problem = $piece['mark'] === "PK\x03\x04" && str_starts_with((string) @gzinflate(substr($bytes, 30 + $piece['name'], $piece['size'])), '<?xml')
            ? null
            : 'el archivo quedó mal armado';
    } catch (Throwable $error) {
        $problem = $error->getMessage();
    } finally {
        if ($excel !== null) {
            @unlink($excel);
        }
    }
    $say('Servidor', $problem === null ? 'bien' : 'FALLA', $problem === null
        ? 'El Excel funciona: se armó uno de prueba'
        : 'El Excel no funciona en este servidor', array_filter([$problem]));
}

if (! ini_get('opcache.enable') || ini_get('opcache.validate_timestamps')) {
    $say('Servidor', 'bien', 'PHP nota los archivos nuevos: se podrá actualizar cambiando la carpeta (espera de '.(int) ini_get('opcache.revalidate_freq').' segundos)');
} else {
    $say('Servidor', 'AVISO', 'PHP no nota los archivos nuevos (OPcache): al actualizar habrá que pedir al administrador del servidor que reinicie PHP');
}

// --- Resultado -----------------------------------------------------------------------------------

$plural = fn (int $count, string $one, string $many) => $count === 1 ? "1 {$one}" : "{$count} {$many}";
$result = match (true) {
    $counts['FALLA'] > 0 => 'HAY '.$plural($counts['FALLA'], 'PUNTO', 'PUNTOS').' QUE CORREGIR (busca FALLA más abajo)',
    $counts['AVISO'] > 0 => 'SIN FALLAS, con '.$plural($counts['AVISO'], 'aviso', 'avisos').' (busca AVISO más abajo)',
    default => 'TODO CORRECTO',
};

echo 'Revisión del Sistema de Visitas, ', date('d-m-Y H:i:s'), "\n\n";
echo "RESULTADO: {$result}\n";
foreach ($sections as $title => $lines) {
    echo "\n{$title}\n", implode("\n", $lines), "\n";
}
echo "\n";
if ($publicPending) {
    echo "Si no hay fallas: sube el contenido de la carpeta visitas y vuelve a abrir esta página.\n";
}
echo 'Al terminar, BORRA este archivo del servidor (www/', basename(__DIR__), "/server-check.php).\n";
