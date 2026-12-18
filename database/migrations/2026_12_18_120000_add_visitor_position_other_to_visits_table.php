<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega el cargo que se escribe al elegir "Otro" (pedido el 18-12-2026). Solo tiene valor
     * con "Otro"; con un cargo de la lista queda vacío.
     */
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->string('visitor_position_other', 100)->nullable()->after('visitor_position');
        });
    }

    /**
     * Quita la columna.
     */
    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropColumn('visitor_position_other');
        });
    }
};
