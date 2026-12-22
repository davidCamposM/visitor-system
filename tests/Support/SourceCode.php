<?php

namespace Tests\Support;

use FilesystemIterator;
use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Lee el código PHP del proyecto para las pruebas de arquitectura: qué archivos hay, qué clases usa
 * cada uno y qué funciones llama. Mira las piezas del lenguaje (tokens) y no el texto, así que lo
 * escrito en un comentario nunca cuenta como código.
 *
 * Los archivos se nombran desde la raíz del proyecto: "app/Models/Visit.php".
 */
final class SourceCode
{
    /**
     * @var array<string, list<PhpToken>>
     */
    private array $tokens = [];

    /**
     * @var array<string, list<string>>
     */
    private array $dependencies = [];

    public function __construct(private readonly string $root) {}

    /**
     * Archivos PHP de esas carpetas y de las que tienen dentro, en orden alfabético.
     *
     * @return list<string>
     */
    public function files(string ...$folders): array
    {
        $files = [];

        foreach ($folders as $folder) {
            $all = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$this->root}/{$folder}", FilesystemIterator::SKIP_DOTS));

            /** @var SplFileInfo $file */
            foreach ($all as $file) {
                if ($file->getExtension() === 'php') {
                    $files[] = substr($file->getPathname(), strlen($this->root) + 1);
                }
            }
        }

        sort($files);

        return $files;
    }

    public function text(string $path): string
    {
        return file_get_contents("{$this->root}/{$path}");
    }

    /**
     * El código en piezas, sin espacios ni comentarios.
     *
     * @return list<PhpToken>
     */
    public function tokens(string $path): array
    {
        return $this->tokens[$path] ??= array_values(array_filter(
            PhpToken::tokenize($this->text($path)),
            fn (PhpToken $token) => ! $token->isIgnorable(),
        ));
    }

    /**
     * app/Models/Visit.php es App\Models\Visit.
     */
    public function className(string $path): string
    {
        return ucfirst(strtr(substr($path, 0, -strlen('.php')), '/', '\\'));
    }

    /**
     * Clases que usa un archivo, con su nombre completo: las que importa, las escritas con su ruta y
     * las de su misma carpeta, que no se importan. Las de PHP (Closure, Throwable) no cuentan.
     *
     * @return list<string>
     */
    public function dependencies(string $path): array
    {
        return $this->dependencies[$path] ??= $this->findDependencies($path);
    }

    /**
     * Cuáles de esas funciones llama el archivo. Un método con el mismo nombre no cuenta.
     *
     * @param  list<string>  $functions
     * @return list<string>
     */
    public function calls(string $path, array $functions): array
    {
        $tokens = $this->tokens($path);
        $calls = [];

        foreach ($tokens as $i => $token) {
            $name = ltrim($token->text, '\\');

            if ($token->is([T_STRING, T_NAME_FULLY_QUALIFIED])
                && in_array($name, $functions, true)
                && ($tokens[$i + 1]->text ?? '') === '('
                && ! $tokens[$i - 1]->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW])) {
                $calls[] = $name;
            }
        }

        return array_values(array_unique($calls));
    }

    /**
     * Los métodos y las constantes que define una clase.
     *
     * @return list<string>
     */
    public function members(string $path): array
    {
        $tokens = $this->tokens($path);
        $members = [];

        foreach ($tokens as $i => $token) {
            // Una función sin nombre sigue con "(", y una importada, con su ruta. El nombre puede ser una
            // palabra de PHP, como print().
            if ($token->is(T_FUNCTION) && preg_match('/^\w+$/', $tokens[$i + 1]->text)) {
                $members[] = $tokens[$i + 1]->text;
            } elseif ($token->is(T_CONST)) {
                $members[] = $tokens[$i + 1]->text;
            }
        }

        return $members;
    }

    /**
     * Los nombres que usa un archivo: ->nombre, Clase::nombre, <x-componente> y los textos 'nombre' (así se
     * nombran las acciones de una ruta, los permisos, las relaciones y las vistas). No cuenta un texto que
     * solo le pone nombre a un dato: la clave de una lista ('nombre' => …) o una variable de una vista.
     *
     * @return list<string>
     */
    public function uses(string $path): array
    {
        if (str_ends_with($path, '.blade.php')) {
            $code = preg_replace('/\{\{--.*?--\}\}/s', '', $this->text($path));
            preg_match_all('/(?:->|::)(\w+)|<(x-[\w.-]+)|(?:can|include)\w*\(\'([\w.-]+)\'/', $code, $names);

            return array_values(array_filter(array_merge($names[1], $names[2], $names[3])));
        }

        $tokens = $this->tokens($path);
        $uses = [];

        foreach ($tokens as $i => $token) {
            if ($token->is(T_STRING) && $tokens[$i - 1]->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON])) {
                $uses[] = $token->text;
            } elseif ($token->is(T_CONSTANT_ENCAPSED_STRING) && ! $tokens[$i + 1]->is(T_DOUBLE_ARROW)) {
                $uses[] = substr($token->text, 1, -1);
            }
        }

        return $uses;
    }

    /**
     * Cómo se nombra una vista: "visits.show", o "x-form.input" si es un componente.
     */
    public function viewName(string $path): string
    {
        $name = strtr(substr($path, strlen('resources/views/'), -strlen('.blade.php')), '/', '.');

        return str_starts_with($name, 'components.') ? 'x-'.substr($name, strlen('components.')) : $name;
    }

    /**
     * @return list<string>
     */
    public function comments(string $path): array
    {
        if (str_ends_with($path, '.blade.php')) {
            preg_match_all('/\{\{--.*?--\}\}/s', $this->text($path), $comments);

            return $comments[0];
        }

        $comments = array_filter(PhpToken::tokenize($this->text($path)), fn (PhpToken $token) => $token->is([T_COMMENT, T_DOC_COMMENT]));

        return array_values(array_column($comments, 'text'));
    }

    /**
     * Las piezas del cuerpo de cada método, con sus llaves.
     *
     * @return array<string, list<string>>
     */
    public function methodBodies(string $path): array
    {
        $tokens = $this->tokens($path);
        $bodies = [];

        foreach ($tokens as $i => $token) {
            if (! $token->is(T_FUNCTION) || ! $tokens[$i + 1]->is(T_STRING)) {
                continue;
            }

            $name = $tokens[$i + 1]->text;

            // Un método abstracto termina en ";" y no tiene cuerpo.
            while (! in_array($tokens[$i]->text, ['{', ';'], true)) {
                $i++;
            }

            $body = [];
            $depth = 0;

            do {
                $body[] = $tokens[$i]->text;
                $depth += match (true) {
                    $tokens[$i]->is(['{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]) => 1,
                    $tokens[$i]->text === '}' => -1,
                    default => 0,
                };
                $i++;
            } while ($depth > 0);

            $bodies[$name] = $body;
        }

        return $bodies;
    }

    /**
     * @return list<string>
     */
    private function findDependencies(string $path): array
    {
        $own = $this->className($path);
        $namespace = substr($own, 0, strrpos($own, '\\'));
        $tokens = $this->tokens($path);
        $classes = [];

        foreach ($tokens as $i => $token) {
            $previous = $tokens[$i - 1] ?? null;

            if ($token->is(T_NAME_FULLY_QUALIFIED)) {
                $classes[] = ltrim($token->text, '\\');
            } elseif ($token->is(T_NAME_QUALIFIED) && ! $previous?->is(T_NAMESPACE)) {
                $classes[] = $previous?->is([T_USE, T_FUNCTION]) ? $token->text : "{$namespace}\\{$token->text}";
            } elseif ($token->is(T_STRING)
                && ! $previous?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_CONST, T_CASE])
                && is_file(dirname("{$this->root}/{$path}")."/{$token->text}.php")) {
                $classes[] = "{$namespace}\\{$token->text}";
            }
        }

        $classes = array_filter($classes, fn (string $class) => str_contains($class, '\\') && $class !== $own);

        return array_values(array_unique($classes));
    }
}
