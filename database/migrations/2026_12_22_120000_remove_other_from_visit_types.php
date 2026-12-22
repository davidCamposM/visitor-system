<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Quita "Otros" de los tipos de visita (pedido el 22-12-2026). Si alguna visita lo usa, la base de
     * datos lo impide y la migración se detiene: así ninguna visita pierde su tipo.
     */
    public function up(): void
    {
        DB::table('visit_types')->where('code', 'other')->delete();
    }

    /**
     * Lo devuelve al final de la lista, donde estaba.
     */
    public function down(): void
    {
        DB::table('visit_types')->insert(['code' => 'other', 'name' => 'Otros']);
    }
};
