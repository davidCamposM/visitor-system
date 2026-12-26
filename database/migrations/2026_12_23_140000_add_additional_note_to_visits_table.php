<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega la observación adicional (pedida el 23-12-2026). Es opcional: vacía si no se escribió.
     */
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->text('additional_note')->nullable()->after('agreement_institution');
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropColumn('additional_note');
        });
    }
};
