<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Visits\Concerns\BuildsVisitWorld;
use Tests\Feature\Visits\Concerns\ReadsPages;
use Tests\TestCase;

/**
 * Datos que un formulario normal no envía: una lista donde va un texto, o caracteres que no se pueden leer.
 * Nunca terminan en "Algo falló en el sistema": el campo dice qué pasa, y no se guarda nada.
 */
class AlteredRequestsTest extends TestCase
{
    use BuildsVisitWorld, ReadsPages, RefreshDatabase;

    private const PASSWORD = 'ClaveVigente2026';

    private const NEW_PASSWORD = 'ClaveNueva2026';

    private const FORM_KEY = '0d4f6b1e-6c4e-4b2c-9a55-3f1f5c3a7b10';

    /**
     * Las acciones que no reciben ningún dato, solo la dirección.
     */
    private const WITHOUT_DATA = [
        'POST /logout', 'POST /sesion/extender', 'DELETE /visitas/{visit}', 'PATCH /visitas/{visit}/restaurar',
        'PATCH /admin/usuarios/{user}/activar', 'PATCH /admin/usuarios/{user}/desactivar',
    ];

    private const VISIT = [
        'visitor_name' => 'Rosa Contreras',
        'visitor_sex' => 'female',
        'visitor_email' => 'rosa.contreras@example.com',
        'starts_on' => '2027-01-10',
        'ends_on' => '2027-01-12',
        'types' => ['postgraduate'],
        'postgraduate_program' => 'master',
        'origin_institution' => 'Universidad Austral de Chile',
        'visitor_position' => 'other',
        'visitor_position_other' => 'Guardaparques',
        'has_agreement' => 'yes',
        'agreement_with' => 'other',
        'agreement_institution' => 'CONAF',
        'additional_note' => 'Viene con su equipo.',
        'purpose' => 'Dictar un seminario.',
        'country' => 'Chile',
        'location' => 'Auditorio',
    ];

    /**
     * Cada formulario: quién lo envía, su acción, la página donde está y los datos con que se guarda.
     * {visit} es la visita de Ana y {user} es Ana.
     *
     * @return array<string, array{?string, string, string, array<string, mixed>}>
     */
    public static function forms(): array
    {
        $password = ['password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD];
        $account = ['name' => 'Nombre Nuevo', 'email' => 'correo.nuevo@example.com', 'role' => 'authority'];

        return [
            'ingresar' => [null, 'POST /login', '/login', ['email' => 'ana@example.com', 'password' => self::PASSWORD]],
            'registrar una visita' => ['dean', 'POST /visitas', '/visitas/registrar', [...self::VISIT, 'form_key' => self::FORM_KEY, 'responsible_id' => '{user}']],
            'editar una visita' => ['ana', 'PUT /visitas/{visit}', '/visitas/{visit}/editar', [...self::VISIT, 'version' => '1']],
            'renovar el turno' => ['ana', 'PUT /visitas/{visit}/turno', '/visitas/{visit}/editar', ['form_key' => self::FORM_KEY, 'version' => '1']],
            'soltar el turno' => ['ana', 'DELETE /visitas/{visit}/turno', '/visitas/{visit}/editar', ['form_key' => self::FORM_KEY]],
            'reasignar una visita' => ['admin', 'PUT /visitas/{visit}/reasignar', '/visitas/{visit}/reasignar', ['responsible_id' => '{dean}']],
            'crear una cuenta' => ['admin', 'POST /admin/usuarios', '/admin/usuarios/crear', [...$account, ...$password]],
            'editar una cuenta' => ['admin', 'PUT /admin/usuarios/{user}', '/admin/usuarios/{user}/editar', $account],
            'restablecer una contraseña' => ['admin', 'PUT /admin/usuarios/{user}/contrasena', '/admin/usuarios/{user}/editar', $password],
            'cambiar la propia contraseña' => ['ana', 'PUT /mi-contrasena', '/mi-contrasena', ['current_password' => self::PASSWORD, ...$password]],
        ];
    }

    /**
     * Los datos de texto de cada formulario, uno por uno. La confirmación no tiene mensaje propio: su error
     * sale en la contraseña.
     *
     * @return array<string, array{string, string}>
     */
    public static function textFields(): array
    {
        $fields = [];

        foreach (self::forms() as $form => [, , , $data]) {
            foreach (array_diff(array_keys($data), ['types', 'password_confirmation']) as $field) {
                $fields["{$form}: {$field}"] = [$form, $field];
            }
        }

        return $fields;
    }

    /**
     * Si se agrega un formulario, hay que probarlo aquí.
     */
    public function test_every_action_is_tested_or_receives_no_data(): void
    {
        $actions = collect(Router::getRoutes()->getRoutes())
            ->flatMap(fn (Route $route) => array_map(
                fn (string $method) => "{$method} /{$route->uri()}",
                array_diff($route->methods(), ['GET', 'HEAD']),
            ));

        $this->assertEqualsCanonicalizing([...self::WITHOUT_DATA, ...array_column(self::forms(), 1)], $actions->all());
    }

    /**
     * El control: con los datos sin alterar, cada formulario se acepta. Si no, lo demás no probaría nada.
     */
    #[DataProvider('forms')]
    public function test_the_unaltered_form_is_accepted(?string $who, string $action, string $page, array $data): void
    {
        $this->people();

        $this->submit($who, $action, $page, $data)->assertSessionHasNoErrors();
    }

    /**
     * El campo dice qué pasa, la página del formulario se puede abrir con lo demás que se escribió, y no se
     * guarda nada.
     */
    #[DataProvider('textFields')]
    public function test_a_list_instead_of_a_text_is_an_error_of_that_field(string $form, string $field): void
    {
        [$who, $action, $page, $data] = self::forms()[$form];
        $this->people();
        $before = $this->savedData();

        foreach ([['x'], [['x']], ['a' => ['b' => 'x']]] as $list) {
            $response = $this->submit($who, $action, $page, [...$data, $field => $list])
                ->assertRedirect($this->path($page))
                ->assertSessionHasErrors($field);

            $this->followRedirects($response)->assertOk();
            $this->assertSame($before, $this->savedData());
        }
    }

    /**
     * El tipo sí es una lista, pero de textos.
     */
    #[DataProvider('visitForms')]
    public function test_a_list_inside_the_types_is_an_error_of_the_types(string $form): void
    {
        [$who, $action, $page, $data] = self::forms()[$form];
        $this->people();
        $before = $this->savedData();

        foreach ([[['seminar']], ['seminar', ['seminar']], ['a' => ['b' => 'seminar']]] as $types) {
            $response = $this->submit($who, $action, $page, [...$data, 'types' => $types])
                ->assertRedirect($this->path($page))
                ->assertSessionHasErrors(['types' => 'Elige los tipos de la lista.']);

            $this->followRedirects($response)->assertOk();
            $this->assertSame($before, $this->savedData());
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function visitForms(): array
    {
        return ['al registrar' => ['registrar una visita'], 'al editar' => ['editar una visita']];
    }

    /**
     * La página vuelve con el campo vacío (al editar, sin el dato guardado, que no es lo que se envió), su error
     * al lado y lo demás que se escribió.
     */
    #[DataProvider('visitForms')]
    public function test_the_form_comes_back_with_that_field_empty_and_the_rest_as_written(string $form): void
    {
        $this->people();
        [$who, $action, $page, $data] = self::forms()[$form];

        $response = $this->submit($who, $action, $page, [...$data, 'visitor_name' => ['x'], 'purpose' => ['x']]);

        $html = $this->html($this->followRedirects($response)->assertOk()->getContent());

        $this->assertSame('', $html->getElementById('visitor_name')->getAttribute('value'));
        $this->assertSame('El campo nombre de la persona visitante debe ser un texto.', $this->text($html->getElementById('visitor_name-error')));
        $this->assertSame('', $html->getElementById('purpose')->textContent);
        $this->assertSame('El campo objetivo de la visita debe ser un texto.', $this->text($html->getElementById('purpose-error')));
        $this->assertSame('Universidad Austral de Chile', $html->getElementById('origin_institution')->getAttribute('value'));
    }

    /**
     * Al pegar un texto (por ejemplo, desde un PDF) puede venir un carácter nulo, que no se ve. Se quita, como
     * los espacios de los extremos: ni la base de datos ni la contraseña lo aceptan bien.
     */
    #[DataProvider('textForms')]
    public function test_a_null_character_is_removed(string $form, string $field, string $table): void
    {
        [$who, $action, $page, $data] = self::forms()[$form];
        $this->people();
        $text = $data[$field];

        $this->submit($who, $action, $page, [...$data, $field => substr($text, 0, 4)."\0".substr($text, 4)."\0"])
            ->assertSessionHasNoErrors();

        // Letra por letra: la base de datos no distingue ese carácter al comparar.
        $this->assertContains($text, DB::table($table)->pluck($field)->all());
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function textForms(): array
    {
        $fields = [];

        foreach (['visitor_name', 'visitor_email', 'starts_on', 'ends_on', 'origin_institution', 'visitor_position_other', 'agreement_institution', 'additional_note', 'purpose', 'country', 'location'] as $field) {
            $fields["registrar una visita: {$field}"] = ['registrar una visita', $field, 'visits'];
            $fields["editar una visita: {$field}"] = ['editar una visita', $field, 'visits'];
        }

        foreach (['name', 'email'] as $field) {
            $fields["crear una cuenta: {$field}"] = ['crear una cuenta', $field, 'users'];
            $fields["editar una cuenta: {$field}"] = ['editar una cuenta', $field, 'users'];
        }

        return $fields;
    }

    /**
     * La contraseña pegada con ese carácter queda sin él, y sirve para entrar pegada de nuevo o escrita.
     */
    #[DataProvider('passwordForms')]
    public function test_a_password_pasted_with_a_null_character_works(string $form): void
    {
        [$who, $action, $page, $data] = self::forms()[$form];
        $people = $this->people();
        $pasted = "Clave\0Nueva2026\0";

        $this->submit($who, $action, $page, [...$data, 'password' => $pasted, 'password_confirmation' => $pasted])
            ->assertSessionHasNoErrors();

        $account = User::firstWhere('email', $form === 'crear una cuenta' ? $data['email'] : $people['ana']->email);
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $account->password));

        foreach ([$pasted, self::NEW_PASSWORD] as $written) {
            $this->submit(null, 'POST /login', '/login', ['email' => $account->email, 'password' => $written])->assertSessionHasNoErrors();
            $this->assertAuthenticatedAs($account);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function passwordForms(): array
    {
        return ['al crear la cuenta' => ['crear una cuenta'], 'al restablecerla' => ['restablecer una contraseña'], 'al cambiarla' => ['cambiar la propia contraseña']];
    }

    /**
     * Las fechas del filtro llegan en la dirección. Con un carácter nulo valen si lo demás es una fecha; si no,
     * el listado se muestra sin filtrar, con el error junto al campo.
     */
    #[DataProvider('lists')]
    public function test_a_null_character_in_the_filters(string $who, string $list): void
    {
        $this->actingAs($this->people()[$who]);

        $this->get("{$list}?desde=2026-12-01%00&hasta=2026-%0012-31")->assertOk()->assertDontSee('Escribe una fecha válida.');

        foreach (['desde', 'hasta'] as $field) {
            $this->get("{$list}?{$field}=2026-12-01%00zz")->assertOk()->assertSee('Escribe una fecha válida.');
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function lists(): array
    {
        return [
            'Mis visitas' => ['ana', '/mis-visitas'],
            'Visitas de docentes' => ['dean', '/visitas-de-docentes'],
            'Todas las visitas' => ['admin', '/admin/visitas'],
        ];
    }

    /**
     * Las descargas, con una fecha que no sirve, vuelven al listado, que dice cuál es.
     */
    #[DataProvider('downloads')]
    public function test_a_null_character_in_the_download_filters(string $who, string $list): void
    {
        $response = $this->actingAs($this->people()[$who])->get("{$list}/excel?desde=2026-12-01%00zz")->assertRedirect();

        $this->followRedirects($response)->assertOk()->assertSee('Escribe una fecha válida.');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function downloads(): array
    {
        return array_diff_key(self::lists(), ['Todas las visitas' => null]);
    }

    /**
     * Un texto que no está en UTF-8 no lo envía ningún navegador, y no se puede saber qué decía. Se rechaza la
     * petición completa, esté donde esté.
     *
     * @param  array<int|string, mixed>  $altered
     */
    #[DataProvider('unreadableData')]
    public function test_text_that_cannot_be_read_is_rejected(array $altered): void
    {
        $people = $this->people();
        [$who, $action, $page, $data] = self::forms()['registrar una visita'];
        $before = $this->savedData();

        $this->submit($who, $action, $page, [...$data, ...$altered])
            ->assertBadRequest()
            ->assertSee('No se pudo leer lo que se envió');

        $this->assertSame($before, $this->savedData());
        $this->assertAuthenticatedAs($people['dean']);
    }

    /**
     * @return array<string, array{array<int|string, mixed>}>
     */
    public static function unreadableData(): array
    {
        return [
            'en un campo' => [['visitor_name' => "Ros\xE9"]],
            'en medio de un texto' => [['purpose' => "Dictar \xC3\x28 un seminario."]],
            'en una lista' => [['types' => ["semin\xFFar"]]],
            'en un campo que el sistema no usa' => [['otro' => "\xFF"]],
            'en el nombre de un campo' => [["otro\xFF" => 'x']],
            'en un nombre dentro de una lista' => [['types' => ["\xFF" => 'seminar']]],
        ];
    }

    public function test_an_address_that_cannot_be_read_is_rejected(): void
    {
        $this->actingAs($this->people()['ana']);

        foreach (['/mis-visitas?desde=%FF', '/mis-visitas?page=%FF', '/mis-visitas/excel?hasta=%FF', '/mis-visitas?%FF=1', '/visitas/%FF'] as $address) {
            $this->get($address)->assertBadRequest()->assertSee('No se pudo leer lo que se envió');
        }
    }

    /**
     * Lo que sí es texto no se toca: tildes, eñes, emojis, saltos de línea y otros alfabetos.
     */
    public function test_any_other_text_is_saved_as_written(): void
    {
        $this->people();
        [$who, $action, $page, $data] = self::forms()['registrar una visita'];
        $purpose = "Ñandú, «pingüino» y 👩‍🌾\n\t2.ª línea: 森林 — лес";

        $this->submit($who, $action, $page, [...$data, 'purpose' => $purpose])->assertSessionHasNoErrors();

        $this->assertSame($purpose, Visit::firstWhere('visitor_name', $data['visitor_name'])->purpose);
    }

    /**
     * El mundo de las pruebas de visitas, con el correo y la contraseña que usa el ingreso.
     *
     * @return array<string, User>
     */
    private function people(): array
    {
        $people = $this->world();
        $people['ana']->forceFill(['email' => 'ana@example.com', 'password' => self::PASSWORD])->save();

        return $people;
    }

    /**
     * @param  string  $action  método y dirección, como en forms()
     * @param  array<int|string, mixed>  $data
     */
    private function submit(?string $who, string $action, string $page, array $data): TestResponse
    {
        [$method, $address] = explode(' ', $action);
        $who === null ? $this->app['auth']->logout() : $this->actingAs($this->person($who));

        if (is_string($data['responsible_id'] ?? null)) {
            $data['responsible_id'] = $this->path($data['responsible_id']);
        }

        return $this->from($this->path($page))->call($method, $this->path($address), $data);
    }

    private function path(string $address): string
    {
        return strtr($address, [
            '{visit}' => (string) $this->visitNamed('de Ana')->id,
            '{user}' => (string) $this->person('ana')->id,
            '{dean}' => (string) $this->person('dean')->id,
        ]);
    }

    private function person(string $who): User
    {
        return User::where('name', ['ana' => 'Ana Docente', 'dean' => 'Diego Decano', 'admin' => 'Alba Administradora'][$who])->sole();
    }

    /**
     * Todo lo guardado en las cuentas y en las visitas.
     */
    private function savedData(): string
    {
        return json_encode(array_map(fn (string $table) => DB::table($table)->orderBy('id')->get(), ['users', 'visits']), JSON_THROW_ON_ERROR);
    }
}
