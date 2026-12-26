<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega si la visita está amparada por un proyecto de colaboración con la UdeC (pedido el
     * 23-12-2026): sin convenio, con la institución de origen o con otra, que se escribe. Queda vacío en
     * las visitas registradas antes, porque no se sabe.
     */
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->string('agreement', 20)->nullable()->after('visitor_position_other');
            $table->string('agreement_institution')->nullable()->after('agreement');
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropColumn(['agreement', 'agreement_institution']);
        });
    }
};
