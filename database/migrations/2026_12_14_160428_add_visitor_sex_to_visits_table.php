<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega el sexo de la persona visitante (pedido el 14-12-2026). Aún no hay visitas
     * guardadas, así que la columna puede ser obligatoria desde el inicio.
     */
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            // Valor de App\Enums\VisitorSex.
            $table->string('visitor_sex', 10)->after('visitor_name');
        });
    }

    /**
     * Quita la columna.
     */
    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropColumn('visitor_sex');
        });
    }
};
