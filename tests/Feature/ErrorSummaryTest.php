<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Visit;
use Closure;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * RNF-03 (paso 8.3): tras enviar un formulario con errores, un resumen al inicio dice cuántos datos
 * revisar y enlaza a cada campo. resources/js/app.js le da el foco, así el lector de pantalla lo
 * lee primero en vez de empezar por el menú. Los formularios de visita ya lo tenían
 * (VisitValidationTest); la revisión de accesibilidad encontró que los formularios cortos no
 * avisaban nada: el error solo estaba junto al campo.
 */
class ErrorSummaryTest extends TestCase
{
    use RefreshDatabase;

    /**
     * El resumen nombra la cantidad de datos y lleva a cada campo con error, en el orden del
     * formulario. Cada enlace apunta a un elemento que existe en la página.
     *
     * @param  Closure(self): array{User, string, string, string, array<string, mixed>}  $form
     * @param  list<string>  $anchors
     */
    #[DataProvider('forms')]
    public function test_a_form_with_errors_opens_with_a_summary_that_links_to_each_field(Closure $form, string $heading, array $anchors): void
    {
        [$user, $page, $method, $action, $data] = $form($this);

        $response = $this->actingAs($user)->from($page)->followingRedirects()->call($method, $action, $data);

        $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        $summary = $document->querySelector('main [data-error-summary]');
        $this->assertNotNull($summary, 'Falta el resumen de errores.');
        $this->assertSame('-1', $summary->getAttribute('tabindex'), 'El resumen recibe el foco desde app.js.');
        $this->assertSame($heading, trim($summary->querySelector('h2')->textContent));

        $targets = [];
        foreach ($summary->querySelectorAll('a') as $link) {
            $id = substr($link->getAttribute('href'), 1);
            $this->assertNotNull($document->getElementById($id), "El enlace #{$id} no lleva a ningún campo.");
            $targets[] = $id;
        }
        $this->assertSame($anchors, $targets);
    }

    /**
     * @return array<string, array{Closure, string, list<string>}>
     */
    public static function forms(): array
    {
        return [
            'Mi contraseña' => [
                fn () => [User::factory()->teacher()->create(), '/mi-contrasena', 'PUT', '/mi-contrasena', []],
                'Revisa estos 2 datos',
                ['current_password', 'password'],
            ],
            'Crear cuenta' => [
                fn () => [User::factory()->admin()->create(), '/admin/usuarios/crear', 'POST', '/admin/usuarios', ['role' => 'otro']],
                'Revisa estos 4 datos',
                ['name', 'email', 'role', 'password'],
            ],
            'Editar cuenta' => [
                function () {
                    $teacher = User::factory()->teacher()->create();

                    return [User::factory()->admin()->create(), "/admin/usuarios/{$teacher->id}/editar", 'PUT', "/admin/usuarios/{$teacher->id}", ['name' => '', 'email' => 'no-es-correo', 'role' => 'otro']];
                },
                'Revisa estos 3 datos',
                ['name', 'email', 'role'],
            ],
            'Restablecer la contraseña de una cuenta' => [
                function () {
                    $teacher = User::factory()->teacher()->create();

                    return [User::factory()->admin()->create(), "/admin/usuarios/{$teacher->id}/editar", 'PUT', "/admin/usuarios/{$teacher->id}/contrasena", ['password' => 'corta']];
                },
                'Revisa este dato',
                ['password'],
            ],
            'Reasignar una visita' => [
                function () {
                    $visit = Visit::factory()->create();

                    return [User::factory()->admin()->create(), "/visitas/{$visit->id}/reasignar", 'PUT', "/visitas/{$visit->id}/reasignar", ['responsible_id' => '']];
                },
                'Revisa este dato',
                ['responsible_id'],
            ],
        ];
    }

    /**
     * Los mismos formularios, sin lo que se espera tras enviarlos.
     *
     * @return array<string, array{Closure}>
     */
    public static function formPages(): array
    {
        return array_map(fn (array $form): array => [$form[0]], self::forms());
    }

    /**
     * Sin errores no hay resumen.
     */
    #[DataProvider('formPages')]
    public function test_there_is_no_summary_before_sending_the_form(Closure $form): void
    {
        [$user, $page] = $form($this);

        $document = HTMLDocument::createFromString($this->actingAs($user)->get($page)->assertOk()->getContent(), LIBXML_NOERROR);

        $this->assertNull($document->querySelector('[data-error-summary]'));
    }
}
