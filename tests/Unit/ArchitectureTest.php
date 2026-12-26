<?php

namespace Tests\Unit;

use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\SourceCode;

/**
 * Arquitectura de app/: de qué puede depender cada carpeta y qué no puede hacer. Si un cambio rompe
 * una regla, la prueba falla y dice en qué archivo.
 *
 * El núcleo (CORE) tiene las reglas del sistema y no conoce la web (Http) ni la consola (Console): son
 * ellas las que lo usan a él. Sus reglas puras (Domain y Enums) tampoco conocen la base de datos. Lo que
 * necesita de una librería lo pide en un contrato (Contracts), que cumple un adaptador (Adapters).
 */
class ArchitectureTest extends TestCase
{
    /**
     * Carpetas de app/ y de cuáles puede depender cada una.
     */
    private const LAYERS = [
        'Actions' => ['Contracts', 'Domain', 'Enums', 'Models'],
        'Adapters' => ['Contracts'],
        'Console' => ['Actions', 'Domain', 'Enums', 'Models'],
        'Contracts' => [],
        'Domain' => ['Enums'],
        'Enums' => [],
        'Http' => ['Actions', 'Domain', 'Enums', 'Models'],
        'Models' => ['Domain', 'Enums'],
        'Policies' => ['Enums', 'Models'],
        'Providers' => ['Actions', 'Adapters', 'Console', 'Contracts', 'Domain', 'Enums', 'Http', 'Models', 'Policies'],
    ];

    /**
     * Carpetas del núcleo y lo único ajeno que puede usar cada una. Lo demás (web, sesión, archivos,
     * Excel) lo usa quien llama al núcleo.
     */
    private const CORE = [
        'app/Actions' => self::DATABASE,
        'app/Contracts' => self::DATES,
        'app/Domain' => self::DATES,
        'app/Enums' => self::DATES,
        'app/Models' => self::DATABASE,
        'app/Policies' => self::DATABASE,
    ];

    private const DATES = ['App\\', 'Carbon\\'];

    /**
     * Laravel y lo que trae. Cualquier otra librería la usa solo un adaptador.
     */
    private const FRAMEWORK = [...self::DATES, 'Database\\', 'Illuminate\\', 'Laravel\\', 'Symfony\\'];

    /**
     * La base de datos de Laravel y las respuestas de permisos, además de las fechas.
     */
    private const DATABASE = [
        ...self::DATES,
        'Database\\Factories\\',
        'Illuminate\\Auth\\Access\\Response',
        'Illuminate\\Database\\',
        'Illuminate\\Foundation\\Auth\\User',
        'Illuminate\\Support\\Facades\\DB',
    ];

    /**
     * Funciones de Laravel que leen o cambian el estado de la petición, la sesión o la configuración.
     */
    private const GLOBAL_STATE = [
        'abort', 'abort_if', 'abort_unless', 'app', 'auth', 'back', 'cache', 'config', 'cookie', 'dispatch', 'env',
        'event', 'logger', 'old', 'redirect', 'report', 'request', 'resolve', 'response', 'route', 'session', 'url', 'view',
    ];

    private const FILE_HANDLING = [
        'file_get_contents', 'file_put_contents', 'fopen', 'mkdir', 'rename', 'sys_get_temp_dir', 'tempnam', 'unlink',
    ];

    private const DATABASE_WRITES = [
        'attach', 'create', 'decrement', 'delete', 'detach', 'firstOrCreate', 'forceCreate', 'forceDelete', 'increment',
        'insert', 'restore', 'save', 'saveQuietly', 'sync', 'update', 'updateOrCreate', 'updateQuietly', 'upsert',
    ];

    /**
     * Las siete de un recurso de Laravel: index, create, store, show, edit, update y destroy.
     */
    private const MAX_CONTROLLER_ACTIONS = 7;

    /**
     * Con menos piezas que estas, dos métodos iguales se parecen por casualidad: no son una copia.
     */
    private const MIN_COPIED_TOKENS = 25;

    /**
     * Métodos que llama Laravel, no el sistema.
     */
    private const CALLED_BY_LARAVEL = ['attributes', 'boot', 'casts', 'failedValidation', 'messages', 'prepareForValidation', 'register', 'rules', 'transform'];

    /**
     * Archivos que Laravel encuentra solo: los permisos, por el nombre de su modelo; los comandos y las
     * páginas de error, por su carpeta.
     */
    private const FOUND_BY_LARAVEL = ['app/Console/Commands/', 'app/Policies/', 'resources/views/errors/'];

    /**
     * Una fecha o un paso del plan: cuándo cambió algo, no qué hace.
     */
    private const HISTORY = '/\b\d{2}-\d{2}-20\d{2}\b|\bpaso \d|\bmódulo \d/iu';

    private SourceCode $code;

    protected function setUp(): void
    {
        parent::setUp();

        $this->code = new SourceCode(dirname(__DIR__, 2));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function rules(): array
    {
        return [
            'capas' => ['wrongLayers', 'Una carpeta no puede depender de esa otra (LAYERS)'],
            'círculos' => ['circularDependencies', 'Estas clases dependen unas de otras en círculo'],
            'núcleo' => ['coreLeaks', 'El núcleo no usa la web, la sesión, archivos ni otras librerías'],
            'librerías' => ['librariesOutsideAdapters', 'Una librería ajena a Laravel solo la usa un adaptador (Adapters)'],
            'escrituras' => ['writesOutsideActions', 'Solo un caso de uso (Actions) escribe en la base de datos'],
            'validación' => ['requestsThatDoMore', 'Una Form Request solo valida'],
            'controladores' => ['overloadedControllers', 'Un controlador recibe, delega y responde'],
            'fallas ocultas' => ['hiddenFailures', 'Esto esconde una falla o quedó de una depuración'],
            'copias' => ['copiedMethods', 'El mismo método está escrito en dos clases'],
            'vistas' => ['queriesInViews', 'Una vista no consulta la base de datos'],
            'sin uso' => ['unusedCode', 'Nadie usa esto (lo que usan solo las pruebas no cuenta)'],
            'historia' => ['historyInComments', 'Un comentario explica el código de hoy: su historia está en Git y en el CHANGELOG'],
        ];
    }

    #[DataProvider('rules')]
    public function test_the_code_follows_the_rule(string $rule, string $explanation): void
    {
        $broken = $this->{$rule}();

        $this->assertSame([], $broken, "{$explanation}:\n- ".implode("\n- ", $broken));
    }

    public function test_every_folder_declares_its_dependencies(): void
    {
        $folders = array_unique(array_map(fn (string $path) => explode('/', $path)[1], $this->code->files('app')));

        $this->assertSame(array_keys(self::LAYERS), array_values($folders), 'Declara en LAYERS cada carpeta de app/ y de cuáles puede depender.');
    }

    /**
     * @return list<string>
     */
    private function wrongLayers(): array
    {
        $broken = [];

        foreach ($this->code->files('app') as $path) {
            $layer = explode('/', $path)[1];
            $allowed = [$layer, ...self::LAYERS[$layer] ?? []];

            foreach ($this->code->dependencies($path) as $class) {
                [$vendor, $folder] = explode('\\', $class);

                if ($vendor === 'App' && ! in_array($folder, $allowed, true)) {
                    $broken[] = "{$path}: {$class}";
                }
            }
        }

        return $broken;
    }

    /**
     * El camino más corto por el que cada clase vuelve a sí misma, contado una sola vez.
     *
     * @return list<string>
     */
    private function circularDependencies(): array
    {
        $uses = [];

        foreach ($this->code->files('app') as $path) {
            $uses[$this->code->className($path)] = $this->code->dependencies($path);
        }

        $circles = array_filter(array_map(fn (string $class) => $this->wayBackTo($class, $uses), array_keys($uses)));

        return array_values(array_unique(array_map($this->circleName(...), $circles)));
    }

    /**
     * Las clases por las que se pasa desde $start hasta volver a ella (búsqueda en anchura), o null si
     * no se vuelve.
     *
     * @param  array<string, list<string>>  $uses
     * @return list<string>|null
     */
    private function wayBackTo(string $start, array $uses): ?array
    {
        $ways = [[$start]];
        $visited = [];

        while ($way = array_shift($ways)) {
            foreach (array_diff($uses[end($way)] ?? [], $visited) as $next) {
                if ($next === $start) {
                    return $way;
                }

                $visited[] = $next;
                $ways[] = [...$way, $next];
            }
        }

        return null;
    }

    /**
     * "User > Visit > User", partiendo siempre por la primera en orden alfabético.
     *
     * @param  list<string>  $classes
     */
    private function circleName(array $classes): string
    {
        $names = array_map(fn (string $class) => substr($class, strrpos($class, '\\') + 1), $classes);
        $first = array_search(min($names), $names, true);
        $names = [...array_slice($names, $first), ...array_slice($names, 0, $first)];

        return implode(' > ', [...$names, $names[0]]);
    }

    /**
     * @return list<string>
     */
    private function coreLeaks(): array
    {
        $broken = [];

        foreach ($this->code->files(...array_keys(self::CORE)) as $path) {
            $libraries = self::CORE[implode('/', array_slice(explode('/', $path), 0, 2))];

            foreach ($this->code->dependencies($path) as $class) {
                if (! array_any($libraries, fn (string $library) => str_starts_with($class, $library))) {
                    // De una librería externa basta su nombre, aunque se usen varias de sus clases.
                    $broken[] = "{$path}: ".(str_starts_with($class, 'Illuminate\\') ? $class : strtok($class, '\\'));
                }
            }

            foreach ($this->code->calls($path, [...self::GLOBAL_STATE, ...self::FILE_HANDLING]) as $function) {
                $broken[] = "{$path}: {$function}()";
            }
        }

        return array_values(array_unique($broken));
    }

    /**
     * @return list<string>
     */
    private function librariesOutsideAdapters(): array
    {
        $broken = [];

        foreach ($this->code->files('app') as $path) {
            foreach (str_starts_with($path, 'app/Adapters/') ? [] : $this->code->dependencies($path) as $class) {
                if (! array_any(self::FRAMEWORK, fn (string $library) => str_starts_with($class, $library))) {
                    $broken[] = "{$path}: ".strtok($class, '\\');
                }
            }
        }

        return array_values(array_unique($broken));
    }

    /**
     * Llamadas que guardan, cambian o borran datos: ->update(…) sobre cualquier objeto y
     * Modelo::create(…) sobre un modelo.
     *
     * @return list<string>
     */
    private function writesOutsideActions(): array
    {
        $broken = [];

        foreach ($this->code->files('app/Console', 'app/Http', 'app/Policies', 'app/Providers') as $path) {
            $tokens = $this->code->tokens($path);

            foreach ($tokens as $i => $token) {
                if (! in_array($token->text, self::DATABASE_WRITES, true) || $tokens[$i + 1]->text !== '(') {
                    continue;
                }

                // $this->cache->increment() cuenta en la caché: no cambia los datos del sistema.
                $onObject = $tokens[$i - 1]->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR]) && $tokens[$i - 2]->text !== 'cache';
                $onModel = $tokens[$i - 1]->is(T_DOUBLE_COLON)
                    && in_array("App\\Models\\{$tokens[$i - 2]->text}", $this->code->dependencies($path), true);

                if ($onObject || $onModel) {
                    $broken[] = "{$path}: {$token->text}()";
                }
            }
        }

        return array_values(array_unique($broken));
    }

    /**
     * Una Form Request que inicia sesión, cuenta intentos o cambia las vistas hace el trabajo de otro.
     *
     * @return list<string>
     */
    private function requestsThatDoMore(): array
    {
        $broken = [];

        foreach ($this->code->files('app/Http/Requests') as $path) {
            foreach ($this->code->dependencies($path) as $class) {
                if (str_starts_with($class, 'Illuminate\\Support\\Facades\\')) {
                    $broken[] = "{$path}: {$class}";
                }
            }

            foreach ($this->code->calls($path, self::GLOBAL_STATE) as $function) {
                $broken[] = "{$path}: {$function}()";
            }
        }

        return $broken;
    }

    /**
     * @return list<string>
     */
    private function overloadedControllers(): array
    {
        $facades = ['Illuminate\\Support\\Facades\\File', 'Illuminate\\Support\\Facades\\Storage'];
        $broken = [];

        foreach ($this->code->files('app/Http/Controllers') as $path) {
            $code = implode(' ', array_column($this->code->tokens($path), 'text'));

            if (preg_match_all('/\bpublic function (?!__construct\b)/', $code) > self::MAX_CONTROLLER_ACTIONS) {
                $broken[] = "{$path}: más de ".self::MAX_CONTROLLER_ACTIONS.' acciones';
            }

            if ($this->code->calls($path, self::FILE_HANDLING) !== [] || array_intersect($facades, $this->code->dependencies($path)) !== []) {
                $broken[] = "{$path}: maneja archivos";
            }
        }

        return $broken;
    }

    /**
     * Un catch vacío y el @ callan un error; env() fuera de config/ da null cuando la configuración está
     * en caché.
     *
     * @return list<string>
     */
    private function hiddenFailures(): array
    {
        $broken = [];

        foreach ($this->code->files('app') as $path) {
            $code = implode(' ', array_column($this->code->tokens($path), 'text'));

            if (preg_match('/\bcatch \([^)]*\) \{ \}/', $code)) {
                $broken[] = "{$path}: catch vacío";
            }

            foreach ($this->code->tokens($path) as $token) {
                if ($token->is(['@', T_EXIT])) {
                    $broken[] = "{$path}: {$token->text}";
                }
            }

            foreach ($this->code->calls($path, ['dd', 'dump', 'env', 'print_r', 'ray', 'var_dump']) as $function) {
                $broken[] = "{$path}: {$function}()";
            }
        }

        return $broken;
    }

    /**
     * @return list<string>
     */
    private function copiedMethods(): array
    {
        $places = [];

        foreach ($this->code->files('app') as $path) {
            foreach ($this->code->methodBodies($path) as $name => $body) {
                if (count($body) >= self::MIN_COPIED_TOKENS) {
                    $places["{$name}() ".implode(' ', $body)][] = $path;
                }
            }
        }

        $broken = [];

        foreach ($places as $method => $paths) {
            if (count($paths) > 1) {
                $broken[] = strtok($method, ' ').': '.implode(' y ', $paths);
            }
        }

        return $broken;
    }

    /**
     * Un permiso (@can) nombra el modelo con ::class; cualquier otro uso es una consulta.
     *
     * @return list<string>
     */
    private function queriesInViews(): array
    {
        $models = implode('|', array_map(fn (string $path) => basename($path, '.php'), $this->code->files('app/Models')));
        $broken = [];

        foreach ($this->code->files('resources/views') as $path) {
            preg_match_all("/\\b(?:{$models}|DB)::(?!class\\b)\\w+/", $this->code->text($path), $queries);

            foreach ($queries[0] as $query) {
                $broken[] = "{$path}: {$query}()";
            }
        }

        return $broken;
    }

    /**
     * Métodos, constantes, clases y vistas que nada nombra fuera de las pruebas. Se comparan los nombres:
     * uno que se repite en otra clase puede pasar sin aviso, pero lo que aparece aquí de verdad sobra.
     *
     * @return list<string>
     */
    private function unusedCode(): array
    {
        $files = $this->code->files('app', 'bootstrap', 'config', 'resources/views', 'routes');
        $used = array_flip(array_merge(self::CALLED_BY_LARAVEL, ...array_map($this->code->uses(...), $files)));
        $classes = array_flip(array_merge(...array_map($this->code->dependencies(...), $files)));
        $broken = [];

        foreach ($this->code->files('app', 'resources/views') as $path) {
            $isView = str_starts_with($path, 'resources/views/');
            $isUsed = $isView ? isset($used[$this->code->viewName($path)]) : isset($classes[$this->code->className($path)]);

            if (! $isUsed && ! array_any(self::FOUND_BY_LARAVEL, fn (string $folder) => str_starts_with($path, $folder))) {
                $broken[] = $path;
            }

            foreach ($isView ? [] : $this->code->members($path) as $name) {
                // Un atributo como periodLabel() se lee period_label; los métodos con __ los llama PHP.
                if (! isset($used[$name]) && ! isset($used[Str::snake($name)]) && ! str_starts_with($name, '__')) {
                    $broken[] = "{$path}: {$name}";
                }
            }
        }

        return $broken;
    }

    /**
     * Las migraciones son la historia de las tablas: ahí sí va.
     *
     * @return list<string>
     */
    private function historyInComments(): array
    {
        $files = $this->code->files('app', 'bootstrap', 'config', 'database/factories', 'database/seeders', 'deploy', 'resources/views', 'routes', 'tests');
        $broken = [];

        foreach ($files as $path) {
            foreach ($this->code->comments($path) as $comment) {
                if (preg_match(self::HISTORY, $comment, $found)) {
                    $broken[] = "{$path}: {$found[0]}";
                }
            }
        }

        return $broken;
    }
}
