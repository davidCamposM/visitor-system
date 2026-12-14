<?php

use App\Enums\VisitStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Quita el estado guardado: desde el 14-12-2026 se calcula con las fechas (RF-07), así que
     * guardarlo solo permitiría que quedara desactualizado.
     */
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropColumn('status');
        });
    }

    /**
     * Vuelve a poner la columna y la llena con el estado que corresponde a las fechas de hoy.
     */
    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->string('status', 20)->default(VisitStatus::Upcoming->value)->after('ends_on');
        });

        $today = now()->toDateString();

        DB::table('visits')->where('starts_on', '<=', $today)->where('ends_on', '>=', $today)
            ->update(['status' => VisitStatus::InProgress->value]);
        DB::table('visits')->where('ends_on', '<', $today)
            ->update(['status' => VisitStatus::Finished->value]);
    }
};
