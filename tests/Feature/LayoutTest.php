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
     * texto alternativo), el escudo en el encabezado de las demás páginas y el ícono
     * de la pestaña en todas.
     */
    public function test_pages_show_the_faculty_logo(): void
    {
        $this->get('/login')
            ->assertSee('src="'.asset('images/logo-udec.png').'"', false)
            ->assertSee('alt="Universidad de Concepción"', false)
            ->assertSee('href="'.asset('favicon.ico').'"', false);

        $this->actingAs(User::factory()->create())
            ->get('/mi-contrasena')
            ->assertSee('src="'.asset('images/escudo-udec.png').'"', false)
            ->assertSee('alt="Universidad de Concepción"', false)
            ->assertSee('href="'.asset('favicon.ico').'"', false);

        foreach (['images/logo-udec.png', 'images/escudo-udec.png', 'favicon.ico', 'apple-touch-icon.png'] as $file) {
            $this->assertFileExists(public_path($file));
        }
    }

    /**
     * La pantalla de entrada tiene dos mitades: el panel azul con la identidad (nombre del
     * sistema, Facultad y logo completo en su encabezado; la versión al pie) y el formulario.
     * El logo es blanco sobre transparente y su fondo es el del panel (bg-navy): así el azul
     * del logo y el del resto del sistema son siempre el mismo. Con el logo completo, el
     * escudo sobraría.
     */
    public function test_the_login_screen_has_an_identity_panel_and_the_form(): void
    {
        config(['app.version' => '9.8.7']);

        $page = HTMLDocument::createFromString($this->get('/login')->getContent(), LIBXML_NOERROR);
        $header = $page->querySelector('header');

        $this->assertNotNull($header, 'La entrada tiene un panel de identidad.');
        $this->assertNotNull($header->querySelector('img[src="'.asset('images/logo-udec.png').'"]'), 'El logo va en el panel.');
        $this->assertStringContainsString(config('app.name'), $header->textContent);
        $this->assertStringContainsString('Facultad de Ciencias Forestales', $header->textContent);

        $panel = $header->parentElement;
        $this->assertTrue($panel->classList->contains('bg-navy'), 'El panel es del azul del sistema.');
        $this->assertStringContainsString('Versión 9.8.7', $panel->querySelector('footer')?->textContent ?? '', 'La versión va al pie del panel.');

        $this->assertNotNull($page->querySelector('main form[action="'.route('login').'"]'), 'El formulario va en el contenido.');
        $this->assertNull($page->querySelector('main img'), 'El contenido es solo el formulario.');
        $this->assertNull($page->querySelector('img[src="'.asset('images/escudo-udec.png').'"]'), 'La entrada no repite el escudo.');
    }

    /**
     * El panel va siempre a la izquierda del formulario, también en el teléfono y la tablet:
     * ambos comparten una fila que en ningún tamaño de pantalla se apila, se envuelve ni se
     * invierte. Cambian los tamaños, no la posición; cómo se ve cada tamaño se revisa en
     * capturas.
     */
    public function test_the_identity_panel_stays_left_of_the_form_on_every_screen(): void
    {
        $page = HTMLDocument::createFromString($this->get('/login')->getContent(), LIBXML_NOERROR);
        $panel = $page->querySelector('header')?->parentElement;
        $main = $page->querySelector('main');

        $this->assertNotNull($panel);
        $this->assertNotNull($main);

        $row = $main->parentElement;
        $this->assertTrue($row->isSameNode($panel->parentElement), 'El panel y el formulario comparten la fila.');

        $order = array_keys(array_filter(
            iterator_to_array($row->children, false),
            fn (Element $child) => $child->isSameNode($panel) || $child->isSameNode($main),
        ));
        $this->assertTrue($row->children[$order[0]]->isSameNode($panel), 'El panel va primero, a la izquierda.');

        $this->assertTrue($row->classList->contains('flex'), 'La fila es flexible.');
        $this->assertSame([], preg_grep('/(^|:)(flex-col|flex-col-reverse|flex-row-reverse|flex-wrap|flex-wrap-reverse|grid|block)$/', iterator_to_array($row->classList)), 'La fila no se apila en ningún tamaño.');

        foreach ([$panel, $main] as $half) {
            $this->assertSame([], preg_grep('/(^|:)(order-\S+|hidden|absolute|fixed)$/', iterator_to_array($half->classList)), 'Ninguna mitad cambia de lugar ni se oculta.');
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
            'administrador' => [Role::Admin, ['Todas las visitas', 'Visitas eliminadas', 'Cuentas', 'Mi contraseña']],
        ];
    }
}
