<?php

namespace App\Adapters;

use RuntimeException;

/**
 * Arma un archivo .zip sin la extensión zip de PHP, que el servidor no tiene. Un .xlsx es un .zip.
 *
 * Comprime y escribe cada archivo a medida que llega su contenido, que nunca está todo en la memoria. Cada
 * uno empieza con su ficha (tamaño, suma de control), que solo se conoce al terminarlo: se deja el espacio y
 * close() la completa. Así queda como lo espera cualquier programa, sin las variantes del formato para
 * cuando no se puede volver atrás.
 */
class ZipFile
{
    /**
     * Versión del formato que hace falta para leerlo (2.0) y compresión "deflate".
     */
    private const VERSION = 20;

    private const DEFLATE = 8;

    /**
     * El formato pide una fecha para cada archivo: el 1 de enero de 1980, la primera que admite. La del
     * documento es la de su descarga.
     */
    private const DATE = 0x0021;

    /**
     * @var resource
     */
    private $file;

    private int $size = 0;

    /**
     * Nombre, ficha y posición de cada archivo.
     *
     * @var list<array{string, string, int}>
     */
    private array $entries = [];

    /**
     * @param  string  $path  se crea, o se reemplaza lo que tenga
     * @param  int  $limit  el mayor número que cabe en los 4 bytes que el formato da a tamaños y posiciones
     */
    public function __construct(string $path, private readonly int $limit = 0xFFFFFFFF)
    {
        $this->file = fopen($path, 'wb') ?: throw new RuntimeException('No se pudo abrir el archivo.');
    }

    /**
     * @param  iterable<string>  $content  por partes, en orden
     */
    public function add(string $name, iterable $content): void
    {
        $start = $this->size;
        $this->append($this->header($name, $this->details($name)));

        $begin = $this->size;
        $length = 0;
        $checksum = hash_init('crc32b');
        $deflate = deflate_init(ZLIB_ENCODING_RAW) ?: throw new RuntimeException('No se pudo comprimir.');

        foreach ($content as $chunk) {
            $length += strlen($chunk);
            hash_update($checksum, $chunk);
            $this->append(deflate_add($deflate, $chunk, ZLIB_NO_FLUSH));
        }

        $this->append(deflate_add($deflate, '', ZLIB_FINISH));

        if (max($length, $this->size) > $this->limit) {
            throw new RuntimeException('El archivo es demasiado grande para un .zip.');
        }

        $details = $this->details($name, (int) hexdec(hash_final($checksum)), $this->size - $begin, $length);
        $this->entries[] = [$name, $details, $start];
    }

    /**
     * Escribe el índice y completa las fichas. Sin esto el archivo no se puede leer.
     */
    public function close(): void
    {
        $start = $this->size;

        foreach ($this->entries as [$name, $details, $position]) {
            // Sin comentario, en un solo disco y sin atributos.
            $this->append("PK\x01\x02".pack('v', self::VERSION).$details.pack('vvvVV', 0, 0, 0, 0, $position).$name);
        }

        $count = count($this->entries);
        $this->append("PK\x05\x06".pack('vvvvVVv', 0, 0, $count, $count, $this->size - $start, $start, 0));

        foreach ($this->entries as [$name, $details, $position]) {
            fseek($this->file, $position);
            $this->write($this->header($name, $details));
        }

        fclose($this->file);
    }

    private function header(string $name, string $details): string
    {
        return "PK\x03\x04{$details}{$name}";
    }

    /**
     * Lo que la ficha y el índice dicen igual de un archivo. Mide siempre lo mismo.
     */
    private function details(string $name, int $checksum = 0, int $compressed = 0, int $length = 0): string
    {
        return pack('vvvvvVVVvv', self::VERSION, 0, self::DEFLATE, 0, self::DATE, $checksum, $compressed, $length, strlen($name), 0);
    }

    private function append(string|false $bytes): void
    {
        $this->size += $this->write($bytes);
    }

    private function write(string|false $bytes): int
    {
        if ($bytes === false || fwrite($this->file, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('No se pudo escribir el archivo.');
        }

        return strlen($bytes);
    }
}
