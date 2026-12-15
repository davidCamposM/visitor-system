<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * "Mis visitas" se lee en el orden de este índice (RNF-05, paso 5.3): las visitas de una
     * persona por fecha de inicio y, con la misma fecha, por número de registro (MariaDB agrega
     * el id al final de cada índice). Así la base de datos no ordena todas las visitas de la
     * persona para mostrar 20.
     *
     * El índice sirve también a la clave foránea del responsable, así que el que tenía solo para
     * ella sobra: la tabla queda con la misma cantidad de índices.
     */
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->index(['responsible_id', 'starts_on']);
        });

        // MariaDB quita solo el índice que creó él mismo para la clave foránea; el que deja down()
        // se quita aquí.
        if (Schema::hasIndex('visits', 'visits_responsible_id_foreign')) {
            Schema::table('visits', function (Blueprint $table) {
                $table->dropIndex('visits_responsible_id_foreign');
            });
        }
    }

    /**
     * Vuelve al índice propio de la clave foránea; sin él, MariaDB no deja quitar este.
     */
    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->index('responsible_id', 'visits_responsible_id_foreign');
            $table->dropIndex(['responsible_id', 'starts_on']);
        });
    }
};
