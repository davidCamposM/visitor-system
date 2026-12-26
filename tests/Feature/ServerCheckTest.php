<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * La revisión del servidor (deploy/server-check.php). Se sube, se abre en el navegador y se borra. Compara
 * lo que llegó al servidor con el paquete, archivo por archivo, y la base de datos con la esperada, sin
 * mostrar ninguna clave. La lista de archivos la escribe deploy/file-list.sh.
 */
class ServerCheckTest extends TestCase
{
    use RefreshDatabase;

    private const VERSION_FOLDER = 'visitas-privado/version-9.9.9';

    /** La página corre en otro proceso: solo ve lo que ya quedó guardado, no una transacción. */
    protected array $connectionsToTransact = [];

    private string $dir;

    private User $admin;

    private array $env;

    /**
     * Un servidor en miniatura, completo y correcto, con las carpetas de www.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/visitas-revision-'.Str::random(8);
        $this->admin = User::factory()->admin()->create();

        foreach ([
            'visitas/build', 'visitas-privado/storage/framework/views', 'visitas-privado/storage/logs',
            self::VERSION_FOLDER.'/app', 'base-de-datos', 'temporal',
        ] as $folder) {
            File::makeDirectory("{$this->dir}/{$folder}", recursive: true);
        }

        $this->write('visitas/index.php', str_replace('__VERSION__', '9.9.9', File::get(base_path('deploy/stubs/index.php'))));
        $this->write('visitas/build/app.css', 'body { color: black }');
        $this->write('visitas-privado/.htaccess', File::get(base_path('deploy/stubs/private.htaccess')));
        $this->write(self::VERSION_FOLDER.'/app/Ejemplo.php', '<?php // el código');
        $this->write(self::VERSION_FOLDER.'/composer.lock', File::get(base_path('composer.lock')));
        File::copyDirectory(database_path('migrations'), $this->path(self::VERSION_FOLDER.'/database/migrations'));
        $this->expectTables($this->tables());
        $this->writeFileList();

        // Lo que no viene en el paquete: las dependencias (aquí, un enlace a las del proyecto), la
        // configuración y la propia página.
        symlink(base_path('vendor'), $this->path(self::VERSION_FOLDER.'/vendor'));
        File::copy(base_path('deploy/server-check.php'), $this->path('visitas/server-check.php'));

        $db = config('database.connections.'.config('database.default'));
        $this->env = [
            'APP_ENV' => 'production',
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_DEBUG' => 'false',
            'APP_URL' => 'https://facultad.example/visitas',
            'DB_HOST' => $db['host'],
            'DB_PORT' => $db['port'],
            'DB_DATABASE' => $db['database'],
            'DB_USERNAME' => $db['username'],
            'DB_PASSWORD' => "'{$db['password']}'",
        ];
        $this->writeEnv();
    }

    protected function tearDown(): void
    {
        User::query()->delete();
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    public function test_a_complete_upload_passes_every_check(): void
    {
        $output = $this->check();

        $this->assertStringContainsString('RESULTADO: TODO CORRECTO', $output);
        $this->assertStringNotContainsString('FALLA', $output);
        $this->assertStringNotContainsString('AVISO', $output);

        // 13 migraciones, Ejemplo.php, composer.lock y el .htaccess; index.php y app.css.
        $migrations = count(File::files(database_path('migrations')));
        $private = $migrations + 3;
        $this->assertStringContainsString("Código de la versión 9.9.9: {$private} de {$private} archivos iguales a los del paquete", $output);
        $this->assertStringContainsString('Carpeta pública: 2 de 2 archivos iguales a los del paquete', $output);
        $tables = count($this->tables());
        $this->assertStringContainsString("Tablas: {$tables} de {$tables}", $output);
        $this->assertStringContainsString("Migraciones aplicadas: {$migrations} de {$migrations}", $output);
        $this->assertStringContainsString('Hay una cuenta de administrador activa', $output);
        $this->assertStringContainsString('El Excel funciona: se armó uno de prueba', $output);
        $this->assertStringContainsString('BORRA este archivo del servidor (www/visitas/server-check.php)', $output);

        // Ninguna clave, y ningún rastro de haber probado si se puede escribir ni del Excel.
        $this->assertStringNotContainsString(trim($this->env['DB_PASSWORD'], "'"), $output);
        $this->assertStringNotContainsString($this->env['APP_KEY'], $output);
        $this->assertSame([], File::allFiles($this->path('visitas-privado/storage'), hidden: true));
        $this->assertSame([], File::allFiles($this->path('temporal'), hidden: true));
    }

    public function test_it_names_each_missing_changed_unreadable_or_extra_file(): void
    {
        File::delete($this->path(self::VERSION_FOLDER.'/app/Ejemplo.php'));
        $this->write('visitas/build/app.css', 'body { color: bla');
        chmod($this->path(self::VERSION_FOLDER.'/composer.lock'), 0000);
        $this->write(self::VERSION_FOLDER.'/storage/logs/laravel.log', 'arrastrado a la carpeta equivocada');

        $output = $this->check();

        $this->assertStringContainsString('RESULTADO: HAY 2 PUNTOS QUE CORREGIR', $output);
        $this->assertStringContainsString('- falta: visitas-privado/version-9.9.9/app/Ejemplo.php', $output);
        $this->assertStringContainsString('- distinto al del paquete: visitas/build/app.css', $output);
        $this->assertStringContainsString('- PHP no lo puede leer: visitas-privado/version-9.9.9/composer.lock', $output);
        $this->assertStringContainsString('Hay 1 archivo que no es del paquete', $output);
        $this->assertStringContainsString('- visitas-privado/version-9.9.9/storage/logs/laravel.log', $output);

        // Si son muchos, nombra los primeros 20 y dice cuántos más hay.
        foreach (range(1, 24) as $i) {
            $this->write(self::VERSION_FOLDER."/storage/logs/{$i}.log", 'x');
        }
        $output = $this->check();
        $this->assertStringContainsString('Hay 25 archivos que no son del paquete', $output);
        $this->assertStringContainsString('- … y 5 más', $output);
    }

    public function test_it_can_run_before_the_public_folder_is_uploaded(): void
    {
        // Lo primero que se sube a www/visitas es la revisión: así se comprueba antes de abrir.
        File::delete($this->path('visitas/index.php'));
        File::deleteDirectory($this->path('visitas/build'));

        $output = $this->check();

        $this->assertStringContainsString('RESULTADO: SIN FALLAS, con 1 aviso', $output);
        $this->assertStringContainsString('La carpeta pública todavía no está subida', $output);
        $this->assertStringContainsString('Código de la versión 9.9.9:', $output);
        $this->assertStringContainsString('vuelve a abrir esta página', $output);

        // A medio subir sí es una falla: falta la entrada.
        $this->write('visitas/build/app.css', 'body { color: black }');
        $this->assertStringContainsString('- falta: visitas/index.php', $this->check());

        // Sin la entrada, se revisa la versión más nueva: la 9.10.0 viene después de la 9.9.9.
        File::makeDirectory($this->path('visitas-privado/version-9.10.0'));
        $output = $this->check();
        $this->assertStringContainsString('visitas-privado/version-9.10.0/archivos.sha256', $output);
        $this->assertStringContainsString('No se pudo revisar el .env ni la base de datos: faltan archivos del código', $output);
    }

    public function test_an_update_is_checked_from_its_new_folder(): void
    {
        // Otra versión anterior, funcionando al lado, no interfiere.
        File::makeDirectory($this->path('visitas-privado/version-9.10.0'));
        File::move($this->path('visitas'), $this->path('visitas-nueva'));

        $output = $this->check('visitas-nueva');

        $this->assertStringContainsString('RESULTADO: TODO CORRECTO', $output);
        $this->assertStringContainsString('Código de la versión 9.9.9:', $output);
        $this->assertStringContainsString('www/visitas-nueva/server-check.php', $output);
    }

    public function test_without_the_file_list_it_does_not_say_that_everything_is_fine(): void
    {
        File::delete($this->path(self::VERSION_FOLDER.'/archivos.sha256'));

        $output = $this->check();

        $this->assertStringContainsString('RESULTADO: HAY 1 PUNTO QUE CORREGIR', $output);
        $this->assertStringContainsString('No está la lista de archivos (visitas-privado/version-9.9.9/archivos.sha256)', $output);
    }

    public function test_it_detects_an_incomplete_database(): void
    {
        $this->expectTables([...$this->tables(), 'tabla_que_falta']);
        $this->write(self::VERSION_FOLDER.'/database/migrations/2099_01_01_000000_migracion_que_falta.php', '<?php');
        $this->writeFileList();
        // Un administrador inactivo no sirve, y un docente activo no lo reemplaza.
        $this->admin->forceFill(['is_active' => false])->save();
        User::factory()->teacher()->create();

        $output = $this->check();

        $this->assertStringContainsString('RESULTADO: HAY 3 PUNTOS QUE CORREGIR', $output);
        $this->assertStringContainsString('- falta: tabla_que_falta', $output);
        $this->assertStringContainsString('- falta: 2099_01_01_000000_migracion_que_falta', $output);
        $this->assertStringContainsString('No hay ninguna cuenta de administrador activa', $output);
    }

    public function test_a_wrong_password_is_explained_and_never_shown(): void
    {
        $this->env['DB_PASSWORD'] = "'clave-equivocada-2026'";
        $this->writeEnv();

        $output = $this->check();

        $this->assertStringContainsString('No se pudo entrar a la base de datos: el usuario o la contraseña no son correctos', $output);
        $this->assertStringNotContainsString('clave-equivocada-2026', $output);
        $this->assertStringNotContainsString($this->env['DB_USERNAME'].'\'@', $output);
    }

    public function test_a_badly_written_env_is_explained_without_quoting_it(): void
    {
        $this->env['DB_PASSWORD'] = 'clave con espacios sin comillas';
        $this->writeEnv();

        $output = $this->check();

        $this->assertStringContainsString('El .env tiene un valor mal escrito', $output);
        $this->assertStringNotContainsString('con espacios sin comillas', $output);
    }

    public function test_it_detects_an_unsafe_configuration(): void
    {
        $this->env = [...$this->env, 'APP_ENV' => 'local', 'APP_DEBUG' => 'true', 'APP_KEY' => '', 'APP_URL' => 'http://facultad.example/visitas', 'CACHE_STORE' => 'array'];
        $this->writeEnv();

        $output = $this->check();

        $this->assertStringContainsString('- APP_ENV debe ser production', $output);
        $this->assertStringContainsString('- APP_DEBUG debe ser false', $output);
        $this->assertStringContainsString('- falta la llave APP_KEY', $output);
        $this->assertStringContainsString('- APP_URL debe empezar con https:// y terminar en /visitas', $output);
        $this->assertStringContainsString('- CACHE_STORE debe ser database', $output);
    }

    public function test_login_attempts_must_be_counted_in_the_database(): void
    {
        // En la memoria o en archivos, el límite de intentos por cuenta dejaría de funcionar sin avisar.
        foreach (['array', 'null', 'file', ''] as $store) {
            $this->env['CACHE_STORE'] = $store;
            $this->writeEnv();
            $this->assertStringContainsString('- CACHE_STORE debe ser database', $this->check(), "CACHE_STORE={$store}");
        }

        // Escrito en el .env o sin escribir: el sistema usa la base de datos si no se le dice otra cosa.
        $this->env['CACHE_STORE'] = 'database';
        $this->writeEnv();
        $this->assertStringContainsString('RESULTADO: TODO CORRECTO', $this->check());
    }

    public function test_it_detects_what_the_server_does_not_allow(): void
    {
        chmod($this->path('visitas-privado/storage/logs'), 0555);
        File::deleteDirectory($this->path('visitas-privado/storage/framework/views'));
        $this->write(self::VERSION_FOLDER.'/composer.lock', json_encode(['packages' => [
            ['name' => 'uno/uno', 'require' => ['php' => '^8.4', 'ext-json' => '*', 'ext-extension_que_falta' => '*']],
        ], 'platform' => ['php' => '^8.4', 'ext-otra_que_falta' => '*']]));
        $this->writeFileList(['visitas-privado/storage/framework/views']);

        $output = $this->check(https: false);

        $this->assertStringContainsString('- visitas-privado/storage/logs', $output);
        $this->assertStringContainsString('- visitas-privado/storage/framework/views', $output);
        $this->assertStringNotContainsString("- visitas-privado/storage\n", $output);
        $this->assertStringContainsString('- extension_que_falta', $output);
        $this->assertStringContainsString('- otra_que_falta', $output);
        $this->assertStringNotContainsString('- json', $output);
        $this->assertStringContainsString('PHP no ve el HTTPS', $output);
    }

    public function test_it_detects_a_server_where_the_excel_does_not_work(): void
    {
        $output = $this->check(php: ['-d', 'disable_functions=deflate_init']);

        $this->assertStringContainsString('RESULTADO: HAY 1 PUNTO QUE CORREGIR', $output);
        $this->assertMatchesRegularExpression('/FALLA  El Excel no funciona en este servidor.*\n +- .*deflate_init/', $output);
        $this->assertStringNotContainsString($this->dir, $output);
        $this->assertSame([], File::allFiles($this->path('temporal'), hidden: true));
    }

    private function path(string $name): string
    {
        return "{$this->dir}/{$name}";
    }

    private function write(string $name, string $content): void
    {
        File::ensureDirectoryExists(dirname($this->path($name)));
        File::put($this->path($name), $content);
    }

    private function writeEnv(): void
    {
        $this->write('visitas-privado/.env', implode("\n", array_map(
            fn (string $key, string|int $value) => "{$key}={$value}",
            array_keys($this->env),
            $this->env,
        )));
    }

    /**
     * Las tablas de la base de estas pruebas. Sin nombrarla, Laravel da las de todas las bases del
     * computador, y otra corrida puede estar creando o borrando las suyas.
     *
     * @return list<string>
     */
    private function tables(): array
    {
        return Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false);
    }

    /**
     * El SQL del paquete, del que sale la lista de tablas esperadas.
     */
    private function expectTables(array $tables): void
    {
        $this->write('base-de-datos/tablas-9.9.9.sql', implode("\n", array_map(
            fn (string $table) => "CREATE TABLE `{$table}` (\n  `id` bigint(20)\n);",
            $tables,
        )));
    }

    /**
     * La lista, escrita por el mismo script que usa deploy/package.sh.
     */
    private function writeFileList(array $missingFolders = []): void
    {
        // En el paquete están todas las carpetas, aunque en el servidor falte alguna.
        array_walk($missingFolders, fn (string $folder) => File::makeDirectory($this->path($folder)));
        // La página no viene dentro de la carpeta pública del paquete.
        $check = $this->path('visitas/server-check.php');
        $uploaded = File::exists($check) && File::delete($check);

        $result = Process::run(['bash', base_path('deploy/file-list.sh'), $this->dir]);
        $this->assertTrue($result->successful(), $result->errorOutput());

        if ($uploaded) {
            File::copy(base_path('deploy/server-check.php'), $check);
        }
        array_walk($missingFolders, fn (string $folder) => File::deleteDirectory($this->path($folder)));
    }

    /**
     * Abre la página como lo haría Apache, en un PHP aparte sin las variables de las pruebas.
     */
    private function check(string $folder = 'visitas', bool $https = true, array $php = []): string
    {
        $server = $https ? "\$_SERVER['HTTPS'] = 'on'; " : '';
        $result = Process::path($this->path($folder))
            ->command(['env', '-i', 'PATH='.getenv('PATH'), 'TMPDIR='.$this->path('temporal'), PHP_BINARY, ...$php, '-r', $server."require 'server-check.php';"])
            ->run();
        $this->assertTrue($result->successful(), $result->errorOutput().$result->output());
        $this->assertSame('', $result->errorOutput());

        return $result->output();
    }
}
