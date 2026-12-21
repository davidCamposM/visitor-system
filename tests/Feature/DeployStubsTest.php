<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Paso 9.3: las piezas fijas del paquete para el servidor de la Facultad (deploy/stubs). Allí SFTP
 * solo escribe dentro de la carpeta pública, así que el sistema ocupa dos carpetas: www/visitas
 * (pública) y www/visitas-privado (bloqueada, con el código de cada versión, el .env y storage/).
 */
class DeployStubsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/visitas-stubs-'.Str::random(8);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    public function test_the_public_entry_runs_the_code_of_its_version_with_the_shared_env_and_storage(): void
    {
        // Las carpetas del servidor: el código de la versión es este proyecto.
        File::makeDirectory($this->dir.'/visitas', recursive: true);
        File::makeDirectory($this->dir.'/visitas-privado/storage/framework/views', recursive: true);
        File::makeDirectory($this->dir.'/visitas-privado/storage/logs', recursive: true);
        symlink(base_path(), $this->dir.'/visitas-privado/version-9.9.9');
        // La carpeta pública trae su propio build; se distingue por el nombre del CSS.
        File::copyDirectory(public_path('build'), $this->dir.'/visitas/build');
        $manifest = json_decode(File::get($this->dir.'/visitas/build/manifest.json'), true);
        $manifest['resources/css/app.css']['file'] = 'assets/app-del-paquete.css';
        File::put($this->dir.'/visitas/build/manifest.json', json_encode($manifest));
        File::put($this->dir.'/visitas/index.php', $this->entryFor('9.9.9'));
        File::put($this->dir.'/visitas-privado/.env', implode("\n", [
            'APP_NAME="Sistema de Visitas desde el paquete"',
            'APP_ENV=production',
            'APP_DEBUG=false',
            'APP_KEY=base64:'.base64_encode(random_bytes(32)),
            'APP_URL=https://facultad.example/visitas',
            'SESSION_DRIVER=array',
            'CACHE_STORE=array',
        ]));

        // Lo que Apache le entrega a PHP al pedir https://facultad.example/visitas/login. Sin las
        // variables de las pruebas: todo sale del .env de la carpeta privada.
        $request = var_export([
            'REQUEST_URI' => '/visitas/login', 'REQUEST_METHOD' => 'GET', 'HTTPS' => 'on',
            'HTTP_HOST' => 'facultad.example', 'SERVER_PORT' => '443',
            'SCRIPT_NAME' => '/visitas/index.php', 'PHP_SELF' => '/visitas/index.php',
            'SCRIPT_FILENAME' => $this->dir.'/visitas/index.php',
        ], true);
        $result = Process::path($this->dir.'/visitas')
            ->command(['env', '-i', 'PATH='.getenv('PATH'), PHP_BINARY, '-r', "\$_SERVER = array_merge(\$_SERVER, {$request}); require 'index.php';"])
            ->run();

        $this->assertTrue($result->successful(), $result->errorOutput());
        $html = $result->output();

        // El .env de la carpeta privada manda.
        $this->assertStringContainsString('Sistema de Visitas desde el paquete', $html);
        $this->assertStringContainsString('action="https://facultad.example/visitas/login"', $html);
        // Estilos de la carpeta pública, no los del código de la versión.
        $this->assertStringContainsString('href="https://facultad.example/visitas/build/assets/app-del-paquete.css"', $html);
        // Las vistas compiladas van al storage compartido, no al del código de la versión.
        $this->assertNotEmpty(File::files($this->dir.'/visitas-privado/storage/framework/views'));
    }

    public function test_each_public_entry_points_to_its_own_version(): void
    {
        $entry = $this->entryFor('1.2.3');

        $this->assertStringContainsString("\$code = \$private.'/version-1.2.3';", $entry);
        $this->assertStringNotContainsString('__VERSION__', $entry);
        // En modo de mantenimiento, el aviso está en el storage compartido.
        $this->assertStringContainsString("\$private.'/storage/framework/maintenance.php'", $entry);
    }

    public function test_the_private_folder_is_blocked_twice(): void
    {
        $rules = array_values(array_filter(
            array_map('trim', file(base_path('deploy/stubs/private.htaccess'))),
            fn (string $line) => $line !== '' && ! str_starts_with($line, '#'),
        ));

        // Comprobado en Apache 2.4 (pasos 9.2 y 9.3): si una subcarpeta trae su propio .htaccess,
        // anula uno de los dos bloqueos, pero no ambos.
        $this->assertSame([
            'Require all denied',
            'RewriteEngine On',
            'RewriteOptions InheritDownBefore',
            'RewriteRule ^ - [F]',
        ], $rules);
    }

    public function test_the_server_check_reports_without_showing_the_database_password(): void
    {
        $db = config('database.connections.'.config('database.default'));
        File::makeDirectory($this->dir.'/visitas', recursive: true);
        File::makeDirectory($this->dir.'/visitas-privado/storage/framework/views', recursive: true);
        File::makeDirectory($this->dir.'/visitas-privado/storage/logs', recursive: true);
        File::copy(base_path('deploy/server-check.php'), $this->dir.'/visitas/server-check.php');

        $check = function (string $password) use ($db): string {
            File::put($this->dir.'/visitas-privado/.env', implode("\n", [
                'APP_NAME="Sistema de Visitas"',
                "DB_HOST={$db['host']}",
                "DB_PORT={$db['port']}",
                "DB_DATABASE={$db['database']}",
                "DB_USERNAME={$db['username']}",
                "DB_PASSWORD=\"{$password}\"",
            ]));

            $result = Process::path($this->dir.'/visitas')
                ->command(['env', '-i', 'PATH='.getenv('PATH'), PHP_BINARY, '-r', "\$_SERVER['HTTPS'] = 'on'; require 'server-check.php';"])
                ->run();
            $this->assertTrue($result->successful(), $result->errorOutput());

            return $result->output();
        };

        $output = $check($db['password']);
        $this->assertStringContainsString('PHP ve el HTTPS: sí', $output);
        $this->assertStringContainsString('Puede escribir en visitas-privado/storage/framework/views: sí', $output);
        $this->assertStringContainsString('Puede leer visitas-privado/.env: sí', $output);
        $this->assertStringContainsString('Conexión a la base de datos: sí', $output);
        $this->assertStringContainsString('BORRA este archivo', $output);
        $this->assertStringNotContainsString($db['password'], $output);

        $wrong = 'clave-equivocada-'.Str::random(12);
        $output = $check($wrong);
        $this->assertStringContainsString('Conexión a la base de datos: NO (', $output);
        $this->assertStringNotContainsString($wrong, $output);
    }

    private function entryFor(string $version): string
    {
        return str_replace('__VERSION__', $version, File::get(base_path('deploy/stubs/index.php')));
    }
}
