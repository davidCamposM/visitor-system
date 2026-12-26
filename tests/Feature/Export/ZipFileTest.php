<?php

namespace Tests\Feature\Export;

use App\Adapters\ZipFile;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

/**
 * El .zip que arma el sistema sin la extensión zip. Lo lee la extensión, que sí está donde se ejecutan las
 * pruebas: si no cumpliera el formato, tampoco lo abriría Excel.
 */
class ZipFileTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = tempnam(sys_get_temp_dir(), 'prueba-zip-');
    }

    protected function tearDown(): void
    {
        unlink($this->path);

        parent::tearDown();
    }

    /**
     * CHECKCONS revisa que los datos de cada archivo digan lo mismo al principio y en el índice; leerlo,
     * que su contenido calce con su suma de control.
     */
    public function test_it_is_a_valid_zip_with_every_file_in_order(): void
    {
        $files = [
            'primero.xml' => ['<a>', 'Ñandú', '</a>'],
            'carpeta/segundo.xml' => array_fill(0, 5000, 'texto repetido '),
            'vacío.txt' => [],
            'al azar.bin' => str_split(random_bytes(200_000), 1000),
        ];

        $zip = new ZipFile($this->path);
        foreach ($files as $name => $content) {
            $zip->add($name, $content);
        }
        $zip->close();

        $reader = new ZipArchive;
        $this->assertTrue($reader->open($this->path, ZipArchive::CHECKCONS));
        $this->assertSame(count($files), $reader->numFiles);
        foreach (array_keys($files) as $i => $name) {
            $this->assertSame(implode('', $files[$name]), $reader->getFromIndex($i), $name);
            $this->assertSame($name, $reader->getNameIndex($i, ZipArchive::FL_ENC_RAW));
        }
        $reader->close();
    }

    public function test_the_content_is_compressed(): void
    {
        $this->add(array_fill(0, 10_000, 'La misma visita. '));

        $this->assertLessThan(2_000, filesize($this->path), 'Eran 170.000 bytes.');
    }

    /**
     * RNF-05: comprime cada parte al recibirla. Estas son 40 MB que no se pueden comprimir.
     */
    public function test_the_content_is_never_all_in_memory(): void
    {
        $chunk = random_bytes(1024 ** 2);
        memory_reset_peak_usage();
        $before = memory_get_usage();

        $this->add((function () use ($chunk) {
            for ($i = 0; $i < 40; $i++) {
                yield $chunk;
            }
        })());

        $this->assertGreaterThan(40 * 1024 ** 2, filesize($this->path));
        $this->assertLessThan(6, (memory_get_peak_usage() - $before) / 1024 ** 2, 'Memoria usada, en MB.');
    }

    /**
     * Sin espacio en el disco (/dev/full siempre está lleno), la falla se informa: nunca un archivo cortado.
     */
    public function test_a_full_disk_is_reported(): void
    {
        $zip = new ZipFile('/dev/full');
        $notice = null;
        set_error_handler(function (int $level, string $message) use (&$notice) {
            $notice = $message;

            return true;
        });

        try {
            $zip->add('a.txt', ['texto']);
            $this->fail('La falla debía informarse.');
        } catch (RuntimeException $error) {
            $this->assertSame('No se pudo escribir el archivo.', $error->getMessage());
        } finally {
            restore_error_handler();
        }

        $this->assertStringContainsString('No space left on device', $notice);
    }

    /**
     * El formato anota los tamaños en 4 bytes (4 GB). Un número mayor quedaría cortado, y el archivo, roto.
     */
    public function test_a_file_too_large_for_the_format_is_reported(): void
    {
        $zip = new ZipFile($this->path, limit: 100);
        $zip->add('cabe.txt', ['texto']);

        $this->expectExceptionMessage('El archivo es demasiado grande para un .zip.');

        $zip->add('no cabe.txt', [str_repeat('a', 60), str_repeat('a', 60)]);
    }

    /**
     * @param  iterable<string>  $content
     */
    private function add(iterable $content): void
    {
        $zip = new ZipFile($this->path);
        $zip->add('datos.txt', $content);
        $zip->close();
    }
}
