<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Tipos de visita del diseño (RF-08), en el orden en que el formulario los muestra.
     *
     * Van en una migración y no en un seeder: el sistema no funciona sin ellos, así que se cargan
     * siempre junto con las tablas, en desarrollo, en las pruebas y en el servidor.
     */
    private const TYPES = [
        'undergraduate' => 'Pregrado',
        'postgraduate' => 'Postgrado',
        'seminar' => 'Seminario',
        'other' => 'Otros',
    ];

    /**
     * Carga los cuatro tipos.
     */
    public function up(): void
    {
        DB::table('visit_types')->insert(array_map(
            fn (string $code, string $name) => ['code' => $code, 'name' => $name],
            array_keys(self::TYPES),
            self::TYPES,
        ));
    }

    /**
     * Quita los cuatro tipos. Si alguna visita ya los usa, la base de datos lo impide y la
     * reversión se detiene: así no se pierde la clasificación de las visitas.
     */
    public function down(): void
    {
        DB::table('visit_types')->whereIn('code', array_keys(self::TYPES))->delete();
    }
};
