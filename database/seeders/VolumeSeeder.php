<?php

namespace Database\Seeders;

use App\Enums\Agreement;
use App\Enums\PostgraduateProgram;
use App\Enums\Role;
use App\Enums\VisitorPosition;
use App\Enums\VisitorSex;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use Carbon\CarbonImmutable;
use Faker\Factory as Faker;
use Faker\Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/**
 * Volumen de prueba para medir el rendimiento (RNF-05): 20.000 visitas de los últimos 10 años y los
 * próximos 6 meses, unas cuatro veces lo que la Facultad espera registrar en ese tiempo. Van repartidas
 * entre 50 cuentas propias: 48 docentes (3 con la cuenta desactivada) y 2 autoridades.
 *
 * Los datos se parecen a los reales para que las mediciones valgan: la mayoría de las visitas
 * dura pocos días y algunas, meses; tienen uno o dos tipos; unas pocas están eliminadas; y el
 * reparto es desigual, con personas que concentran muchas más visitas (el peor caso de "Mis
 * visitas").
 *
 * - Siempre son los mismos datos (semilla fija), así las mediciones se pueden repetir.
 * - Cargarlo de nuevo reemplaza el anterior; remove() lo quita sin tocar nada más.
 * - Nadie puede entrar con sus cuentas: la contraseña es al azar y no se guarda en ningún lado.
 * - Nunca en producción.
 *
 * Cargar: php artisan db:seed --class=VolumeSeeder --env=pruebas
 * Quitar: php artisan tinker --env=pruebas --execute="Database\Seeders\VolumeSeeder::remove();"
 */
class VolumeSeeder extends Seeder
{
    /**
     * Visitas del volumen acordado.
     */
    public const VISITS = 20_000;

    /**
     * Correo de las cuentas del volumen: volumen-01@example.com a volumen-50@example.com.
     */
    private const EMAIL = 'volumen-%02d@example.com';

    private const EMAIL_PATTERN = 'volumen-%@example.com';

    /**
     * Cuentas del volumen, por posición: las autoridades están entre las que más visitas tienen.
     */
    private const ACCOUNTS = 50;

    private const AUTHORITIES = [1, 3];

    private const INACTIVE = [12, 27, 41];

    private const SEED = 5300;

    /**
     * Filas por cada inserción en la base de datos.
     */
    private const CHUNK = 1000;

    private const PURPOSES = [
        'Charla sobre manejo sustentable del bosque nativo.',
        'Defensa de tesis de Magíster.',
        'Comisión evaluadora de tesis de Doctorado.',
        'Revisión de avances de tesis de Doctorado.',
        'Seminario de genética forestal.',
        'Clase invitada en el curso de Dendrología.',
        'Reunión de coordinación de un proyecto de investigación conjunto.',
        'Estadía de investigación en el laboratorio de productos forestales.',
        'Visita técnica al vivero de la Facultad.',
        'Taller de sensores remotos aplicados a incendios forestales.',
        'Pasantía de estudiantes de intercambio.',
        'Conferencia sobre cambio climático y ecosistemas forestales.',
        'Trabajo de campo en el predio experimental.',
        'Firma de un convenio de colaboración académica.',
        'Curso corto de sanidad forestal.',
    ];

    /**
     * Ciudad de la universidad de origen y su país. Las de Chile son la mayoría.
     */
    private const CITIES = [
        'Concepción' => 'Chile', 'Valdivia' => 'Chile', 'Talca' => 'Chile', 'Temuco' => 'Chile',
        'La Serena' => 'Chile', 'Santiago' => 'Chile', 'Valparaíso' => 'Chile', 'Chillán' => 'Chile',
        'Osorno' => 'Chile', 'Puerto Montt' => 'Chile', 'Antofagasta' => 'Chile', 'Punta Arenas' => 'Chile',
        'Buenos Aires' => 'Argentina', 'Córdoba' => 'Argentina', 'Mendoza' => 'Argentina', 'Lima' => 'Perú',
        'Cusco' => 'Perú', 'Bogotá' => 'Colombia', 'Medellín' => 'Colombia', 'Quito' => 'Ecuador',
        'Montevideo' => 'Uruguay', 'São Paulo' => 'Brasil', 'Curitiba' => 'Brasil', 'Guadalajara' => 'México',
        'Madrid' => 'España', 'Valencia' => 'España', 'Lleida' => 'España', 'Freiburg' => 'Alemania',
        'Göttingen' => 'Alemania', 'Helsinki' => 'Finlandia', 'Uppsala' => 'Suecia', 'Toronto' => 'Canadá',
        'Vancouver' => 'Canadá', 'Wageningen' => 'Países Bajos', 'Montpellier' => 'Francia',
    ];

    private const LOCATIONS = [
        'Auditorio', 'Sala de reuniones', 'Laboratorio de productos forestales', 'Vivero',
        'Biblioteca', 'Sala de clases', 'Predio experimental', 'Decanato',
    ];

    /**
     * Cargos escritos con "Otro".
     */
    private const OTHER_POSITIONS = [
        'Gerente de operaciones', 'Consultora independiente', 'Funcionario público', 'Guardaparques',
    ];

    /**
     * La mayoría no tiene convenio.
     */
    private const AGREEMENTS = [Agreement::None, Agreement::None, Agreement::Origin, Agreement::None, Agreement::Other];

    private const AGREEMENT_INSTITUTIONS = ['CONAF', 'Instituto Forestal', 'Universidad de Freiburg'];

    private const ADDITIONAL_NOTE = 'Viene con parte de su equipo y necesita un proyector.';

    private Randomizer $random;

    /**
     * Carga el volumen; si ya estaba, lo reemplaza. $visits permite cargar menos en las pruebas.
     */
    public function run(int $visits = self::VISITS): void
    {
        self::refuseInProduction();

        $this->random = new Randomizer(new Mt19937(self::SEED));
        $faker = Faker::create('es_ES');
        $faker->seed(self::SEED);

        try {
            DB::transaction(function () use ($visits, $faker) {
                self::remove();
                $this->createVisits($visits, $this->createAccounts($faker), $faker);
            });
        } finally {
            // La semilla de Faker es global: se devuelve el azar a lo normal.
            mt_srand();
        }

        $this->command?->info(sprintf('Volumen de prueba: %d cuentas y %s visitas.', self::ACCOUNTS, number_format($visits, 0, ',', '.')));
    }

    /**
     * Quita el volumen: sus visitas (con sus tipos), las sesiones y las cuentas. Si una visita
     * de fuera del volumen tiene como responsable, creador o quien la eliminó a una de sus
     * cuentas, no quita nada y lo dice: esa visita es de otra persona.
     */
    public static function remove(): void
    {
        self::refuseInProduction();

        DB::transaction(function () {
            $accounts = User::query()->where('email', 'like', self::EMAIL_PATTERN)->pluck('id');

            if ($accounts->isEmpty()) {
                return;
            }

            $own = fn (Builder $query) => $query->whereIn('responsible_id', $accounts)->whereIn('created_by', $accounts);

            $others = Visit::withTrashed()
                ->whereNot($own)
                ->where(fn (Builder $query) => $query
                    ->whereIn('responsible_id', $accounts)
                    ->orWhereIn('created_by', $accounts)
                    ->orWhereIn('deleted_by', $accounts))
                ->count();

            if ($others > 0) {
                throw new RuntimeException("No se quitó nada: hay {$others} visitas fuera del volumen ligadas a sus cuentas (como responsable, creador o quien la eliminó); reasígnalas o elimínalas antes de quitarlo.");
            }

            // Los tipos de cada visita se borran con ella (clave foránea en cascada).
            Visit::withTrashed()->where($own)->forceDelete();
            DB::table('sessions')->whereIn('user_id', $accounts)->delete();
            User::query()->whereIn('id', $accounts)->delete();
        });
    }

    private static function refuseInProduction(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('El volumen de prueba nunca se carga ni se quita en producción.');
        }
    }

    /**
     * Crea las cuentas del volumen y las devuelve en su orden, con el rol de cada una.
     *
     * @return Collection<int, array{id: int, role: Role}>
     */
    private function createAccounts(Generator $faker): Collection
    {
        // Una sola contraseña al azar para todas, que nadie conoce: así nadie entra con ellas.
        $password = Hash::make(Str::random(40));
        $now = now()->toDateTimeString();
        $names = [];

        // Nombre y apellido distintos para cada cuenta, sin tratamientos como "Sra." que a veces
        // agrega Faker.
        while (count($names) < self::ACCOUNTS) {
            $names["{$faker->firstName()} {$faker->lastName()}"] = true;
        }

        $rows = [];
        foreach (array_keys($names) as $index => $name) {
            $rows[] = [
                'name' => $name,
                'email' => sprintf(self::EMAIL, $index + 1),
                'email_verified_at' => $now,
                'password' => $password,
                'role' => in_array($index, self::AUTHORITIES, true) ? Role::Authority->value : Role::Teacher->value,
                'is_active' => ! in_array($index, self::INACTIVE, true),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('users')->insert($rows);

        $ids = User::query()->where('email', 'like', self::EMAIL_PATTERN)->pluck('id', 'email');

        return collect($rows)->map(fn (array $row) => ['id' => $ids[$row['email']], 'role' => Role::from($row['role'])]);
    }

    /**
     * Crea las visitas en bloques de mil filas: una por una tardaría minutos.
     *
     * @param  Collection<int, array{id: int, role: Role}>  $accounts
     */
    private function createVisits(int $total, Collection $accounts, Generator $faker): void
    {
        $people = $this->people($faker);
        $types = VisitType::query()->pluck('id', 'code');
        $authorities = $accounts->where('role', Role::Authority)->pluck('id')->all();

        // Reparto desigual (ley de Zipf): la cuenta en la posición k recibe un peso de 1 / k^0,8.
        $weights = $accounts->keys()->map(fn (int $index) => 1 / ($index + 1) ** 0.8)->all();
        $weightSum = array_sum($weights);

        $chilean = array_keys(self::CITIES, 'Chile', true);
        $foreign = array_keys(array_diff(self::CITIES, ['Chile']));

        $today = CarbonImmutable::today();
        $first = $today->subYears(10);
        $days = (int) $first->diffInDays($today->addMonths(6));
        $day = fn (int $offset) => $first->addDays($offset)->toDateString();
        $todayOffset = (int) $first->diffInDays($today);

        $rows = [];
        $rowTypes = [];

        for ($i = 0; $i < $total; $i++) {
            $account = $accounts[$this->weighted($weights, $weightSum)];
            [$name, $sex, $email, $position, $positionOther] = $people[$this->random->getInt(0, count($people) - 1)];

            $start = $this->random->getInt(0, $days);
            $chance = $this->random->getInt(1, 100);
            $length = match (true) {
                $chance <= 70 => $this->random->getInt(0, 3),
                $chance <= 95 => $this->random->getInt(4, 30),
                default => $this->random->getInt(31, 180),
            };

            $codes = $this->random->pickArrayKeys($types->all(), $this->random->getInt(1, 100) <= 25 ? 2 : 1);
            $program = in_array('postgraduate', $codes, true)
                ? PostgraduateProgram::cases()[$this->random->getInt(0, count(PostgraduateProgram::cases()) - 1)]->value
                : null;

            // Algunas las registró una autoridad para un docente.
            $creator = $account['role'] === Role::Teacher && $this->random->getInt(1, 100) <= 15
                ? $authorities[$this->random->getInt(0, count($authorities) - 1)]
                : $account['id'];

            $registered = min($start - $this->random->getInt(1, 60), $todayOffset);
            $deleted = $this->random->getInt(1, 100) <= 2
                ? min($registered + $this->random->getInt(1, 30), $todayOffset)
                : null;

            $city = $this->random->getInt(1, 100) <= 60
                ? $chilean[$this->random->getInt(0, count($chilean) - 1)]
                : $foreign[$this->random->getInt(0, count($foreign) - 1)];

            // Por turnos, como el cargo (people).
            $agreement = self::AGREEMENTS[$i % count(self::AGREEMENTS)];

            $rows[] = [
                'visitor_name' => $name,
                'visitor_sex' => $sex,
                'visitor_email' => $email,
                'starts_on' => $day($start),
                'ends_on' => $day($start + $length),
                'postgraduate_program' => $program,
                'origin_institution' => "Universidad de {$city}",
                'visitor_position' => $position,
                'visitor_position_other' => $positionOther,
                'agreement' => $agreement->value,
                'agreement_institution' => $agreement === Agreement::Other ? self::AGREEMENT_INSTITUTIONS[$i % count(self::AGREEMENT_INSTITUTIONS)] : null,
                'additional_note' => $i % 4 === 0 ? self::ADDITIONAL_NOTE : null,
                'purpose' => self::PURPOSES[$this->random->getInt(0, count(self::PURPOSES) - 1)],
                'country' => self::CITIES[$city],
                'location' => self::LOCATIONS[$this->random->getInt(0, count(self::LOCATIONS) - 1)],
                'responsible_id' => $account['id'],
                'created_by' => $creator,
                'created_at' => $day($registered).' 10:00:00',
                'updated_at' => $day($registered).' 10:00:00',
                'deleted_at' => $deleted === null ? null : $day($deleted).' 16:00:00',
                'deleted_by' => $deleted === null ? null : $account['id'],
            ];
            $rowTypes[] = array_map(fn (string $code) => $types[$code], $codes);

            if (count($rows) === self::CHUNK || $i === $total - 1) {
                $this->insertVisits($rows, $rowTypes);
                $rows = $rowTypes = [];
            }
        }
    }

    /**
     * Inserta un bloque de visitas y sus tipos. MariaDB numera seguidas las filas de una misma
     * inserción; se comprueba igual antes de asociar los tipos.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<list<int>>  $rowTypes
     */
    private function insertVisits(array $rows, array $rowTypes): void
    {
        DB::table('visits')->insert($rows);
        $firstId = (int) DB::getPdo()->lastInsertId();

        if ((int) DB::table('visits')->max('id') !== $firstId + count($rows) - 1) {
            throw new RuntimeException('Las visitas insertadas no quedaron numeradas seguidas.');
        }

        $pivot = [];
        foreach ($rowTypes as $offset => $typeIds) {
            foreach ($typeIds as $typeId) {
                $pivot[] = ['visit_id' => $firstId + $offset, 'visit_type_id' => $typeId];
            }
        }
        DB::table('visit_visit_type')->insert($pivot);
    }

    /**
     * Personas visitantes para elegir al azar: nombre, sexo, correo, cargo y, con "Otro", el
     * cargo escrito. El cargo va por turnos, sin usar el azar, para que el resto del volumen siga
     * siendo el mismo de antes.
     *
     * @return list<array{string, string, string, string, string|null}>
     */
    private function people(Generator $faker): array
    {
        $people = [];

        for ($i = 0; $i < 800; $i++) {
            $sex = $i % 2 === 0 ? VisitorSex::Female : VisitorSex::Male;
            $name = ($sex === VisitorSex::Female ? $faker->firstNameFemale() : $faker->firstNameMale()).' '.$faker->lastName().' '.$faker->lastName();
            $position = VisitorPosition::cases()[$i % count(VisitorPosition::cases())];
            $positionOther = $position === VisitorPosition::Other ? self::OTHER_POSITIONS[$i % count(self::OTHER_POSITIONS)] : null;
            $people[] = [$name, $sex->value, Str::slug($name, '.').'@example.org', $position->value, $positionOther];
        }

        return $people;
    }

    /**
     * Posición elegida al azar según los pesos.
     *
     * @param  list<float>  $weights
     */
    private function weighted(array $weights, float $sum): int
    {
        $target = $this->random->nextFloat() * $sum;

        foreach ($weights as $index => $weight) {
            $target -= $weight;

            if ($target < 0) {
                return $index;
            }
        }

        return array_key_last($weights);
    }
}
