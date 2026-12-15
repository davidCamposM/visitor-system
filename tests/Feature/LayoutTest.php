<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LayoutTest extends TestCase
{
    use RefreshDatabase;

    /**
     * RF-11: todas las páginas muestran la versión del sistema, leída de la
     * configuración; tanto las públicas como las que exigen iniciar sesión.
     */
    public function test_pages_show_the_system_version(): void
    {
        config(['app.version' => '9.8.7']);

        $this->get('/login')
            ->assertOk()
            ->assertSee('Versión 9.8.7');

        $this->actingAs(User::factory()->create())
            ->followingRedirects()
            ->get('/')
            ->assertOk()
            ->assertSee('Versión 9.8.7');
    }

    /**
     * La página se declara en español y ofrece un enlace para saltar al contenido
     * a quienes navegan con teclado o lector de pantalla.
     */
    public function test_pages_are_in_spanish_and_offer_a_skip_link(): void
    {
        $this->get('/login')
            ->assertSee('<html lang="es">', false)
            ->assertSee('href="#contenido"', false)
            ->assertSee('id="contenido"', false);
    }

    /**
     * Identidad de la Facultad: el logo completo en la pantalla de entrada (con su
     * texto alternativo), el árbol en el encabezado y el ícono de la pestaña.
     */
    public function test_pages_show_the_faculty_logo(): void
    {
        $this->get('/login')
            ->assertSee('src="'.asset('images/logo-facultad.png').'"', false)
            ->assertSee('alt="Facultad de Ciencias Forestales"', false)
            ->assertSee('src="'.asset('images/arbol-facultad.png').'"', false)
            ->assertSee('href="'.asset('favicon.ico').'"', false);

        foreach (['images/logo-facultad.png', 'images/arbol-facultad.png', 'favicon.ico', 'apple-touch-icon.png'] as $file) {
            $this->assertFileExists(public_path($file));
        }
    }

    /**
     * El menú muestra a cada rol sus pantallas (Fase 2), en este orden. Ocultar un enlace no
     * protege nada: eso lo hace la Policy de cada ruta, que tiene sus propias pruebas.
     *
     * @param  list<string>  $links
     */
    #[DataProvider('menus')]
    public function test_each_role_sees_its_menu(Role $role, array $links): void
    {
        $page = HTMLDocument::createFromString(
            $this->actingAs(User::factory()->create(['role' => $role]))->get('/mi-contrasena')->assertOk()->getContent(),
            LIBXML_NOERROR,
        );

        $this->assertSame($links, array_map(
            fn (Element $link) => trim($link->textContent),
            iterator_to_array($page->querySelectorAll('header nav a'), false),
        ));
    }

    /**
     * @return array<string, array{Role, list<string>}>
     */
    public static function menus(): array
    {
        return [
            'docente' => [Role::Teacher, ['Mis visitas', 'Mi contraseña']],
            'autoridad' => [Role::Authority, ['Mis visitas', 'Visitas de docentes', 'Mi contraseña']],
            'administrador' => [Role::Admin, ['Todas las visitas', 'Cuentas', 'Mi contraseña']],
        ];
    }
}
