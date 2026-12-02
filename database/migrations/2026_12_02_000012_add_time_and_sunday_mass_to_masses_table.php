<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Heure d'une messe et « Messe dominicale » (KAN-106) : `time` (heure, facultative) et `is_sunday_mass` (faux par défaut).
// Les messes existantes restent valides sans heure ; celles d'un dimanche deviennent des messes dominicales (une messe
// anticipée du samedi soir ne se reconnaît pas sans son heure : elle reste à cocher à la main)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('masses', function (Blueprint $table) {
            $table->time('time')->nullable()->after('date');
            $table->boolean('is_sunday_mass')->default(false)->after('time');
        });

        // Le jour de la semaine se lit en PHP : PostgreSQL et SQLite ne le calculent pas avec la même fonction
        $sundays = DB::table('masses')
            ->orderBy('id')
            ->get(['id', 'date',])
            ->filter(fn (object $mass) => CarbonImmutable::parse($mass->date)->isSunday())
            ->pluck('id');

        foreach ($sundays->chunk(500) as $ids) {
            DB::table('masses')->whereIn('id', $ids->all())->update(['is_sunday_mass' => true,]);
        }
    }

    public function down(): void
    {
        Schema::table('masses', function (Blueprint $table) {
            $table->dropColumn(['time', 'is_sunday_mass',]);
        });
    }
};
