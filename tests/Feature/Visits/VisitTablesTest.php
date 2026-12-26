<?php

namespace Tests\Feature\Visits;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VisitTablesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Sin transacción: estas pruebas no guardan datos, y la de reversión crea y borra tablas,
     * algo que MariaDB no puede deshacer dentro de una transacción.
     */
    protected array $connectionsToTransact = [];

    /**
     * Migraciones de las visitas, en el orden en que se aplican. Incluye la carga del catálogo:
     * si no se revirtiera junto con su tabla, la tabla volvería a crearse vacía.
     */
    private const MIGRATIONS = [
        'database/migrations/2026_12_14_153300_create_visit_types_table.php',
        'database/migrations/2026_12_14_153301_create_visits_table.php',
        'database/migrations/2026_12_14_153302_create_visit_visit_type_table.php',
        'database/migrations/2026_12_14_153303_fill_visit_types_catalog.php',
        'database/migrations/2026_12_14_160428_add_visitor_sex_to_visits_table.php',
        'database/migrations/2026_12_14_162259_remove_status_from_visits_table.php',
        'database/migrations/2026_12_15_155540_add_list_order_index_to_visits_table.php',
        'database/migrations/2026_12_17_120000_add_visitor_position_to_visits_table.php',
        'database/migrations/2026_12_18_120000_add_visitor_position_other_to_visits_table.php',
        'database/migrations/2026_12_22_120000_remove_other_from_visit_types.php',
        'database/migrations/2026_12_22_200000_create_edit_turns_table.php',
        'database/migrations/2026_12_22_200001_add_version_to_visits_table.php',
        'database/migrations/2026_12_22_210000_add_form_key_to_visits_table.php',
        'database/migrations/2026_12_23_100000_add_agreement_to_visits_table.php',
        'database/migrations/2026_12_23_140000_add_additional_note_to_visits_table.php',
    ];

    /**
     * RF-05: una columna obligatoria por cada dato del formulario, más el sexo de la persona visitante; las
     * fechas guardan solo el día.
     */
    public function test_visits_table_has_a_required_column_for_each_field_of_the_form(): void
    {
        $fields = [
            'visitor_name', 'visitor_sex', 'visitor_email', 'starts_on', 'ends_on',
            'origin_institution', 'purpose', 'country', 'location',
        ];

        foreach ($fields as $name) {
            $this->assertFalse($this->column('visits', $name)['nullable'], "visits.{$name} debe ser obligatoria.");
        }

        $this->assertSame('date', $this->column('visits', 'starts_on')['type_name']);
        $this->assertSame('date', $this->column('visits', 'ends_on')['type_name']);
        $this->assertSame('text', $this->column('visits', 'purpose')['type_name']);

        // RF-07: el estado se calcula con las fechas, no se guarda.
        $this->assertFalse(Schema::hasColumn('visits', 'status'));
    }

    /**
     * RF-08: el programa (Magíster, Doctorado o Ambos) solo se llena en visitas de Postgrado, y es
     * opcional.
     */
    public function test_postgraduate_program_is_optional(): void
    {
        $this->assertTrue($this->column('visits', 'postgraduate_program')['nullable']);
    }

    /**
     * Cargo en la institución de origen: las visitas registradas antes no lo tienen, así que la columna
     * admite vacío; el formulario lo exige en las nuevas.
     */
    public function test_visitor_position_is_empty_for_visits_registered_before(): void
    {
        $this->assertTrue($this->column('visits', 'visitor_position')['nullable']);
        // El cargo escrito con "Otro".
        $this->assertTrue($this->column('visits', 'visitor_position_other')['nullable']);
    }

    /**
     * Convenio con la UdeC: igual que el cargo, vacío en las visitas registradas antes de preguntarlo.
     */
    public function test_the_agreement_is_empty_for_visits_registered_before(): void
    {
        $this->assertTrue($this->column('visits', 'agreement')['nullable']);
        $this->assertSame('NULL', $this->column('visits', 'agreement')['default'], 'No se da por hecho que no tenían convenio.');
        // La institución, cuando no es la de origen.
        $this->assertTrue($this->column('visits', 'agreement_institution')['nullable']);
    }

    /**
     * La observación adicional es opcional, y puede ser larga, como el objetivo.
     */
    public function test_the_additional_note_is_an_optional_long_text(): void
    {
        $this->assertTrue($this->column('visits', 'additional_note')['nullable']);
        $this->assertSame('text', $this->column('visits', 'additional_note')['type_name']);
    }

    /**
     * RF-04: cada visita queda vinculada a su responsable y a quien la registró. Las cuentas se
     * desactivan en vez de borrarse, así que la base de datos impide borrar una cuenta con visitas.
     */
    public function test_each_visit_is_linked_to_its_responsible_and_its_creator(): void
    {
        $this->assertFalse($this->column('visits', 'responsible_id')['nullable']);
        $this->assertFalse($this->column('visits', 'created_by')['nullable']);

        $keys = $this->foreignKeys('visits');

        foreach (['responsible_id', 'created_by', 'edited_by', 'deleted_by'] as $column) {
            $this->assertArrayHasKey($column, $keys, "visits.{$column} debe apuntar a una cuenta.");
            $this->assertSame('users', $keys[$column]['foreign_table']);
            $this->assertSame(['id'], $keys[$column]['foreign_columns']);
            $this->assertSame('restrict', $keys[$column]['on_delete']);
        }
    }

    /**
     * Eliminación recuperable: la visita se conserva con la fecha y la cuenta que la eliminó.
     */
    public function test_deleted_visits_keep_when_and_who_deleted_them(): void
    {
        $this->assertTrue($this->column('visits', 'deleted_at')['nullable']);
        $this->assertTrue($this->column('visits', 'deleted_by')['nullable']);
    }

    /**
     * RF-06: las visitas registradas antes parten en la versión 1, sin nadie que las haya editado.
     */
    public function test_visits_have_a_version_and_who_edited_them_last(): void
    {
        $this->assertFalse($this->column('visits', 'version')['nullable']);
        $this->assertSame('1', $this->column('visits', 'version')['default']);
        $this->assertTrue($this->column('visits', 'edited_by')['nullable']);
        $this->assertTrue($this->column('visits', 'edited_at')['nullable']);
    }

    /**
     * RF-04: una sola visita por formulario y cuenta. Ese índice sirve también a la clave foránea de quien la
     * registró. El del correo es para buscar visitas parecidas.
     */
    public function test_a_form_registers_only_one_visit(): void
    {
        $this->assertTrue($this->column('visits', 'form_key')['nullable']);
        $this->assertTrue(Schema::hasIndex('visits', ['created_by', 'form_key'], 'unique'));
        $this->assertSame('users', $this->foreignKeys('visits')['created_by']['foreign_table']);
        $this->assertTrue(Schema::hasIndex('visits', ['visitor_email']));
    }

    /**
     * RF-06: la base de datos admite un solo turno por visita. Se va con la visita o la cuenta, si se
     * borran. Sus fechas no cambian solas: MariaDB lo haría con una columna timestamp.
     */
    public function test_a_visit_has_only_one_edit_turn(): void
    {
        $this->assertTrue(Schema::hasIndex('edit_turns', ['visit_id'], 'primary'));

        foreach (['visit_id' => 'visits', 'user_id' => 'users'] as $column => $table) {
            $this->assertSame($table, $this->foreignKeys('edit_turns')[$column]['foreign_table']);
            $this->assertSame('cascade', $this->foreignKeys('edit_turns')[$column]['on_delete']);
        }

        foreach (['started_at', 'expires_at'] as $column) {
            $this->assertSame('datetime', $this->column('edit_turns', $column)['type_name']);
        }
    }

    /**
     * RF-08: el catálogo de tipos guarda un código estable y único y el nombre que ve el usuario.
     */
    public function test_each_visit_type_has_a_unique_code_and_a_name(): void
    {
        $this->assertTrue(Schema::hasColumns('visit_types', ['id', 'code', 'name']));
        $this->assertTrue(Schema::hasIndex('visit_types', ['code'], 'unique'));
    }

    /**
     * RF-08: una visita tiene cada tipo una sola vez. Si la visita se borra definitivamente, sus
     * tipos se van con ella; un tipo en uso no se puede quitar del catálogo.
     */
    public function test_a_visit_has_each_type_only_once(): void
    {
        $this->assertTrue(Schema::hasIndex('visit_visit_type', ['visit_id', 'visit_type_id'], 'primary'));

        $keys = $this->foreignKeys('visit_visit_type');

        $this->assertSame('visits', $keys['visit_id']['foreign_table']);
        $this->assertSame('cascade', $keys['visit_id']['on_delete']);
        $this->assertSame('visit_types', $keys['visit_type_id']['foreign_table']);
        $this->assertSame('restrict', $keys['visit_type_id']['on_delete']);
    }

    /**
     * RNF-05: índices para los filtros por fecha y para las visitas de cada responsable, en el orden de
     * "Mis visitas". Ese índice sirve también a la clave foránea, así que no queda otro solo para ella.
     */
    public function test_visits_are_indexed_for_the_date_filters_and_the_responsible(): void
    {
        $this->assertTrue(Schema::hasIndex('visits', ['starts_on', 'ends_on']));
        $this->assertTrue(Schema::hasIndex('visits', ['responsible_id', 'starts_on']));
        $this->assertFalse(Schema::hasIndex('visits', ['responsible_id']));
    }

    /**
     * Las migraciones se pueden revertir (por ejemplo, si una actualización sale mal) sin tocar
     * las cuentas, y volver a aplicar.
     */
    public function test_visit_tables_can_be_rolled_back_and_created_again(): void
    {
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => self::MIGRATIONS]));

        try {
            foreach (['edit_turns', 'visit_visit_type', 'visits', 'visit_types'] as $table) {
                $this->assertFalse(Schema::hasTable($table), "La tabla {$table} debió eliminarse.");
            }

            $this->assertTrue(Schema::hasTable('users'));
        } finally {
            // Deja la base de pruebas como estaba aunque falle una aserción.
            $this->assertSame(0, Artisan::call('migrate', ['--path' => self::MIGRATIONS]));
        }

        foreach (['visit_types', 'visits', 'visit_visit_type', 'edit_turns'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "La tabla {$table} debió volver a crearse.");
        }

        $this->assertSame(3, DB::table('visit_types')->count(), 'El catálogo debió volver a cargarse.');
    }

    /**
     * También se puede volver atrás solo una, sin tocar el resto de la tabla. Se usa el archivo y no el
     * comando, que la anotaría en otro grupo: las pruebas siguientes ya no podrían revertir las demás.
     *
     * @param  list<string>  $added
     */
    #[DataProvider('migrationsThatAddColumns')]
    public function test_the_added_columns_can_be_rolled_back_alone(string $file, array $added): void
    {
        $columns = Schema::getColumnListing('visits');
        $migration = require database_path("migrations/{$file}.php");

        $migration->down();

        try {
            $this->assertSame($added, array_values(array_diff($columns, Schema::getColumnListing('visits'))));
        } finally {
            $migration->up();
        }

        $this->assertSame($columns, Schema::getColumnListing('visits'));
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function migrationsThatAddColumns(): array
    {
        return [
            'convenio' => ['2026_12_23_100000_add_agreement_to_visits_table', ['agreement', 'agreement_institution']],
            'observación' => ['2026_12_23_140000_add_additional_note_to_visits_table', ['additional_note']],
        ];
    }

    /**
     * Datos de una columna: tipo, si admite vacío, etc.
     *
     * @return array<string, mixed>
     */
    private function column(string $table, string $name): array
    {
        $column = collect(Schema::getColumns($table))->firstWhere('name', $name);

        $this->assertNotNull($column, "Falta la columna {$table}.{$name}.");

        return $column;
    }

    /**
     * Claves foráneas de una tabla, indexadas por su columna.
     *
     * @return array<string, array<string, mixed>>
     */
    private function foreignKeys(string $table): array
    {
        return collect(Schema::getForeignKeys($table))
            ->keyBy(fn (array $key) => implode(',', $key['columns']))
            ->all();
    }
}
