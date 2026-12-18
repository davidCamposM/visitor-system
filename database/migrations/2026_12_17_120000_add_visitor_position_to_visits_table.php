<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega el cargo de la persona visitante en su institución de origen (pedido el
     * 17-12-2026). Las visitas ya registradas no lo tienen, así que la columna admite vacío; el
     * formulario lo exige en las nuevas y al editar.
     */
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            // Valor de App\Enums\VisitorPosition.
            $table->string('visitor_position', 20)->nullable()->after('origin_institution');
        });
    }

    /**
     * Quita la columna.
     */
    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropColumn('visitor_position');
        });
    }
};
