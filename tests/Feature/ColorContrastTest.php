<?php

namespace Tests\Feature;

use App\Models\User;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * RNF-03 (paso 8.3): contraste de los colores del sistema, calculado con la fórmula de WCAG 2.2
 * a partir de la paleta de resources/css/app.css. Así un cambio de color que dificulte la lectura
 * hace fallar las pruebas.
 *
 * - Texto: al menos 4,5 a 1 con su fondo (WCAG 1.4.3).
 * - Borde de un campo: al menos 3 a 1 con lo que lo rodea, para ver dónde escribir (WCAG 1.4.11).
 */
class ColorContrastTest extends TestCase
{
    use RefreshDatabase;

    private const TEXT = 4.5;

    private const COMPONENT = 3.0;

    /**
     * Cada color de texto con los fondos sobre los que se usa.
     */
    public function test_text_colors_are_readable_on_their_backgrounds(): void
    {
        $pairs = [
            ['ink', 'paper'], ['ink', 'white'],
            ['muted', 'paper'], ['muted', 'white'],
            ['navy', 'paper'], ['navy', 'white'],
            ['navy-dark', 'paper'], ['navy-dark', 'white'],
            ['leaf', 'paper'], ['leaf', 'white'],
            ['danger', 'paper'], ['danger', 'white'],
            ['white', 'navy'], ['white', 'navy-dark'], ['navy-soft', 'navy'],
        ];

        foreach ($pairs as [$text, $background]) {
            $ratio = $this->contrast($this->color($text), $this->color($background));

            $this->assertGreaterThanOrEqual(self::TEXT, $ratio, sprintf('text-%s sobre %s: %.2f a 1.', $text, $background, $ratio));
        }
    }

    /**
     * El formulario de visita muestra "Estado: Próxima", "En curso" o "Finalizada" en una etiqueta
     * con fondo de color, sobre el fondo de la página. La revisión encontró "En curso" en 4,24 a 1.
     */
    public function test_the_form_status_labels_are_readable(): void
    {
        $page = $this->page('/visitas/registrar');

        $labels = $page->querySelectorAll('[data-visit-status] [data-status]');
        $this->assertSame(3, $labels->length);

        foreach ($labels as $label) {
            $background = $this->over($this->classColor($label, 'bg'), $this->color('paper'));
            $ratio = $this->contrast($this->classColor($label, 'text'), $background);

            $this->assertGreaterThanOrEqual(self::TEXT, $ratio, sprintf('Estado %s: %.2f a 1.', $label->getAttribute('data-status'), $ratio));
        }
    }

    /**
     * El borde de los campos de texto, de fecha, de selección y de texto largo se distingue del
     * fondo de la página y del blanco del campo. Antes era 1,4 a 1: un campo vacío casi no se veía.
     */
    public function test_field_borders_stand_out(): void
    {
        // Una autoridad con un docente a quien asignar ve también la lista de responsables.
        User::factory()->teacher()->create();
        $page = $this->page('/visitas/registrar', User::factory()->authority()->create());

        foreach (['input[name="visitor_name"]', 'input[name="starts_on"]', 'select[name="responsible_id"]', 'textarea[name="purpose"]'] as $selector) {
            $border = $this->classColor($page->querySelector($selector), 'border');

            foreach (['white', 'paper'] as $around) {
                $ratio = $this->contrast($border, $this->color($around));

                $this->assertGreaterThanOrEqual(self::COMPONENT, $ratio, sprintf('Borde de %s sobre %s: %.2f a 1.', $selector, $around, $ratio));
            }
        }
    }

    private function page(string $url, ?User $user = null): HTMLDocument
    {
        $response = $this->actingAs($user ?? User::factory()->teacher()->create())->get($url)->assertOk();

        return HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    }

    /**
     * Color de una clase de Tailwind del elemento (bg-…, text-…, border-…), con su transparencia si
     * la tiene (bg-leaf/12).
     *
     * @return array{int, int, int, float}
     */
    private function classColor(Element $element, string $utility): array
    {
        foreach (preg_split('/\s+/', $element->getAttribute('class')) as $class) {
            if (preg_match("/^{$utility}-([a-z]+(?:-[a-z]+)*)(?:\/(\d+))?$/", $class, $match) && $this->hasColor($match[1])) {
                return [...array_slice($this->color($match[1]), 0, 3), isset($match[2]) ? $match[2] / 100 : 1.0];
            }
        }

        $this->fail("Sin color {$utility}-… en: ".$element->getAttribute('class'));
    }

    /**
     * Un color con transparencia sobre un fondo opaco.
     *
     * @param  array{int, int, int, float}  $color
     * @param  array{int, int, int, float}  $background
     * @return array{int, int, int, float}
     */
    private function over(array $color, array $background): array
    {
        $alpha = $color[3];

        return [
            (int) round($color[0] * $alpha + $background[0] * (1 - $alpha)),
            (int) round($color[1] * $alpha + $background[1] * (1 - $alpha)),
            (int) round($color[2] * $alpha + $background[2] * (1 - $alpha)),
            1.0,
        ];
    }

    /**
     * Relación de contraste de WCAG entre dos colores opacos.
     *
     * @param  array{int, int, int, float}  $a
     * @param  array{int, int, int, float}  $b
     */
    private function contrast(array $a, array $b): float
    {
        $lighter = max($this->luminance($a), $this->luminance($b));
        $darker = min($this->luminance($a), $this->luminance($b));

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    /**
     * @param  array{int, int, int, float}  $color
     */
    private function luminance(array $color): float
    {
        [$r, $g, $b] = array_map(function (int $channel): float {
            $value = $channel / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, array_slice($color, 0, 3));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    /**
     * @return array{int, int, int, float}
     */
    private function color(string $name): array
    {
        $hex = $this->palette()[$name] ?? $this->fail("La paleta no tiene el color {$name}.");

        return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2)), 1.0];
    }

    private function hasColor(string $name): bool
    {
        return array_key_exists($name, $this->palette());
    }

    /**
     * Los colores de @theme en resources/css/app.css, más el blanco.
     *
     * @return array<string, string>
     */
    private function palette(): array
    {
        preg_match_all('/--color-([a-z-]+):\s*(#[0-9a-f]{6});/i', file_get_contents(resource_path('css/app.css')), $matches, PREG_SET_ORDER);

        return ['white' => '#ffffff', ...array_column($matches, 2, 1)];
    }
}
